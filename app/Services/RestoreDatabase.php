<?php

namespace App\Services;

use Generator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDO;
use App\Exceptions\RestoreGagal;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Restore database e-Rapor dari berkas ZIP backup (format spatie: db-dumps/*.sql — dari tombol Backup, backup otomatis
 * `app:update`, backup PHP DumpPostgres, maupun pg_dump format plain).
 *
 * Berbeda dengan `backup:restore` (paket wnx) yang menghapus tabel skema public saja lalu menjalankan psql tanpa
 * ON_ERROR_STOP — galat diabaikan diam-diam, skema ref/dapodik tidak ikut terganti, dan tidak ada jalan kembali —
 * di sini:
 *
 * 1. Berkas DIPERIKSA dulu tanpa menyentuh database: ZIP terbaca, berisi satu dump .sql, tabel inti e-Rapor ada,
 *    seluruh pernyataan SQL termasuk jenis yang diizinkan (lihat periksaPernyataan()).
 * 2. Database sekarang DIBACKUP (bisa dilewati, tidak disarankan).
 * 3. Penghapusan isi lama + impor seluruh dump berjalan dalam SATU TRANSAKSI PostgreSQL lewat PDO (tanpa psql).
 *    Galat di pernyataan mana pun, tabel inti tidak lengkap, atau proses PHP terhenti di tengah jalan → transaksi
 *    dibatalkan PostgreSQL → database kembali PERSIS seperti sebelum restore.
 * 4. Setelah tersimpan: `app:update --db-lewat --paksa` menyesuaikan struktur & data referensi dengan versi aplikasi.
 *
 * Progres dilaporkan lewat callback ($lapor) — dipakai halaman Pengaturan → Backup/Restore (berkas status JSON yang
 * dibaca berkala) dan perintah `app:restore-backup`.
 */
class RestoreDatabase
{
    /** Tabel yang wajib ada di dump dan di hasil restore. */
    public const TABEL_INTI = ['public.users', 'public.sekolah', 'public.settings', 'public.migrations', 'ref.semester'];

    /** Extension yang boleh dibuat oleh dump (selain itu ditolak). */
    private const EXTENSION_AMAN = ['plpgsql', 'uuid-ossp', 'pgcrypto', 'pg_trgm', 'citext', 'unaccent'];

    /** Fungsi berbahaya (akses berkas/program server, koneksi luar) — pernyataan yang memuatnya ditolak. */
    private const FUNGSI_TERLARANG = '/\b(pg_read_file|pg_read_binary_file|pg_ls_dir|pg_stat_file|lo_import|lo_export|lo_from_bytea|dblink\w*|pg_execute_server_program|pg_terminate_backend|pg_cancel_backend|pg_reload_conf|pg_rotate_logfile|query_to_xml\w*|set_config\s*\(\s*\'(?!search_path\'))\s*\(?/i';

    /** Baris COPY yang dikirim per panggilan. */
    private const BARIS_PER_KIRIM = 5000;

    /** Path backup "sebelum restore" dari restore terakhir (null = belum/tidak dibuat). */
    public ?string $cadangan = null;

    /** Jumlah byte dump yang sudah dibaca (untuk progres). */
    private int $dibaca = 0;

    /** Nomor baris dump yang sedang dibaca (untuk pesan galat). */
    private int $nomorBaris = 0;

    /** Nama pengaturan (pg_settings) yang dikenal server tujuan: [nama => indeks]. */
    private array $pengaturanServer = [];

    // ------------------------------------------------------------------------------------------------------------
    // Pemeriksaan berkas (tanpa menyentuh database)
    // ------------------------------------------------------------------------------------------------------------

    /**
     * Periksa berkas ZIP backup. Melempar RuntimeException berisi alasan yang bisa dibaca admin bila tidak layak.
     * Mengembalikan ringkasan: nama, ukuran_zip, sql, ukuran_sql, db_asal, pembuat, dibuat, tabel, baris,
     * butuh (fitur PostgreSQL yang dipakai berkas => versi minimal, angka server_version_num).
     */
    public function periksa(string $zip, ?callable $lapor = null): array
    {
        [$arsip, $entri, $ukuranSql] = $this->bukaZip($zip);
        try {
            $info = [
                'nama' => basename($zip),
                'ukuran_zip' => filesize($zip),
                'sql' => $entri,
                'ukuran_sql' => $ukuranSql,
                'db_asal' => preg_match('/postgresql-(.+)\.sql$/i', basename($entri), $m) ? $m[1] : null,
                'pembuat' => 'tidak diketahui',
                'dibuat' => date('Y-m-d H:i:s', filemtime($zip)),
                'tabel' => 0,
                'baris' => 0,
                'butuh' => [],
            ];
            $tabel = [];
            $aliran = $this->aliran($arsip, $entri);
            $kepala = '';
            $terakhir = 0;
            try {
                foreach ($this->urai($aliran, $kepala) as $p) {
                    if ($p[0] === 'sql') {
                        $sql = $this->periksaPernyataan($p[1]);
                        if ($sql !== null) {
                            if (preg_match('/^CREATE\s+(?:UNLOGGED\s+)?TABLE\s+(\S+)/i', $sql, $m)) {
                                $tabel[] = $this->namaBaku($m[1]);
                            }
                            foreach ($this->fiturBaru($sql) as $fitur => $versi) {
                                $info['butuh'][$fitur] = max($info['butuh'][$fitur] ?? 0, $versi);
                            }
                        }
                    } elseif ($p[0] === 'copy') {
                        $info['baris'] += count($p[3]);
                    }
                    if ($lapor && $ukuranSql > 0 && microtime(true) - $terakhir > 1) {
                        $terakhir = microtime(true);
                        $lapor((int) floor(100 * $this->dibaca / $ukuranSql));
                    }
                }
            } finally {
                fclose($aliran);
            }
            if (preg_match('/dibuat e-Rapor \(DumpPostgres\) (\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)/', $kepala, $m)) {
                $info['pembuat'] = 'Backup e-Rapor (PHP)';
                $info['dibuat'] = $m[1];
            } elseif (Str::contains($kepala, 'PostgreSQL database dump')) {
                $info['pembuat'] = 'pg_dump'.(preg_match('/Dumped by pg_dump version (\S+)/', $kepala, $m) ? ' '.$m[1] : '');
            }
            $info['tabel'] = count($tabel);
            $kurang = array_values(array_diff(self::TABEL_INTI, $tabel));
            if ($kurang) {
                throw new RuntimeException('Berkas ini bukan backup database e-Rapor yang lengkap: tabel '.implode(', ', $kurang).' tidak ada di dalamnya.');
            }

            return $info;
        } finally {
            $arsip->close();
        }
    }

    /** Server database tujuan: versi PostgreSQL & nama database. */
    public function server(): array
    {
        $pdo = DB::connection()->getPdo();

        return [
            'versi' => (string) $pdo->query('show server_version')->fetchColumn(),
            'nomor' => (int) $pdo->query('show server_version_num')->fetchColumn(),
            'database' => DB::connection()->getDatabaseName(),
        ];
    }

    /**
     * Fitur di berkas yang tidak dimiliki server tujuan (kosong = cocok). Pengaturan SET yang tidak dikenal,
     * `CREATE SCHEMA IF NOT EXISTS` dan `CREATE SEQUENCE ... AS` disesuaikan otomatis, jadi tidak dihitung di sini.
     * @return string[]
     */
    public function kecocokan(array $info, ?array $server = null): array
    {
        $server ??= $this->server();
        $masalah = [];
        foreach ($info['butuh'] ?? [] as $fitur => $minimal) {
            if ($server['nomor'] < $minimal) {
                $masalah[] = "Berkas memakai {$fitur} yang butuh PostgreSQL ".$this->versiTeks($minimal).' atau lebih baru (server ini PostgreSQL '.$server['versi'].').';
            }
        }

        return $masalah;
    }

    // ------------------------------------------------------------------------------------------------------------
    // Restore
    // ------------------------------------------------------------------------------------------------------------

    /**
     * Restore database dari $zip.
     *
     * $lapor(string $tahap, int $persen, string $pesan) dipanggil di setiap tahap dan berkala selama impor.
     * $uji = true: seluruh langkah dijalankan (tanpa backup) lalu DIBATALKAN — memastikan berkas bisa di-restore
     * tanpa mengubah apa pun.
     * Mengembalikan: info, server, uji, cadangan (path | null), update_ok, update_pesan, durasi (detik).
     * Melempar RestoreGagal (judul, penjelasan, saran, detail teknis, apakah database berubah).
     */
    public function jalankan(string $zip, bool $backupDulu, callable $lapor, bool $uji = false): array
    {
        $mulai = microtime(true);
        $tahap = 'mulai';
        $laporkan = function (string $t, int $persen, string $pesan) use (&$tahap, $lapor) {
            $tahap = $t;
            $lapor($t, $persen, $pesan);
        };
        $cadangan = $this->cadangan = null;
        $turun = false;
        $diubah = false;
        $kunci = null;
        // Seeder bawaan membaca 'database/data/...json' (path relatif): dari web folder kerja PHP adalah public/.
        $folderKerja = getcwd();
        @chdir(base_path());
        try {
            $kunci = $this->kunci();

            // 1. Periksa berkas & kecocokan dengan server — database belum disentuh.
            $laporkan('periksa', 1, 'Memeriksa berkas '.basename($zip).' ...');
            $info = $this->periksa($zip, fn (int $p) => $laporkan('periksa', 1 + (int) ($p * 0.08), 'Memeriksa isi berkas ... '.$p.'%'));
            $laporkan('periksa', 9, 'Berkas layak: '.$info['tabel'].' tabel, '.number_format($info['baris'], 0, ',', '.').' baris data ('.$info['pembuat'].', dibuat '.$info['dibuat'].').');
            $server = $this->server();
            if ($masalah = $this->kecocokan($info, $server)) {
                throw new RestoreGagal(
                    'Berkas backup tidak cocok dengan server database ini',
                    'Berkas dibuat dari PostgreSQL yang lebih baru dan memakai fitur yang tidak dimiliki server ini. '.implode(' ', $masalah),
                    [
                        'Perbarui PostgreSQL di server ini ke versi yang disebut di atas, lalu ulangi restore.',
                        'Atau pakai berkas backup yang dibuat dari server dengan versi PostgreSQL yang sama.',
                    ],
                );
            }
            $laporkan('periksa', 10, 'Server database: PostgreSQL '.$server['versi'].', database "'.$server['database'].'" — cocok.');

            // Mode pemeliharaan: tidak ada yang mengubah data antara backup dan restore.
            $turun = $this->aplikasi('down');

            // 2. Backup database sekarang.
            if ($uji) {
                $laporkan('backup', 12, 'Mode uji: tidak perlu backup karena tidak ada yang disimpan.');
            } elseif ($backupDulu) {
                $laporkan('backup', 12, 'Membackup database sekarang (sebelum restore), mohon tunggu ...');
                $hasil = app(BackupDatabase::class)->jalankan();
                $cadangan = $this->cadangan = $hasil['berkas'];
                $this->catatLog('SEBELUM RESTORE', 'akan dipulihkan dari '.basename($zip), basename($cadangan));
                $laporkan('backup', 30, 'Backup tersimpan: '.basename($cadangan).' ('.$this->ukuran($hasil['ukuran']).').');
            } else {
                $laporkan('backup', 30, 'Backup database sekarang DILEWATI atas permintaan.');
            }

            // 3. Hapus isi lama + impor, satu transaksi (mode uji: selalu dibatalkan di akhir).
            $laporkan('impor', 31, $uji
                ? 'Menguji penggantian isi database (semua dibatalkan di akhir) ...'
                : 'Mengganti isi database (satu transaksi; bila gagal semua dibatalkan) ...');
            $this->impor($zip, $info, fn (int $p, string $pesan) => $laporkan('impor', 31 + (int) ($p * 0.59), $pesan), !$uji);

            if ($uji) {
                $this->catatLog('UJI RESTORE', 'berhasil: '.basename($zip).' ('.$info['dibuat'].')', '-');
                $laporkan('selesai', 100, 'Uji berhasil: berkas ini bisa di-restore. Semua perubahan uji sudah dibatalkan, database tidak berubah.');

                return ['info' => $info, 'server' => $server, 'uji' => true, 'cadangan' => null, 'update_ok' => true, 'update_pesan' => '', 'durasi' => round(microtime(true) - $mulai)];
            }

            $diubah = true;
            $this->catatLog('RESTORE', 'dari '.basename($zip).' ('.$info['dibuat'].')', $cadangan ? basename($cadangan) : '-');
            $laporkan('impor', 90, 'Database berhasil diganti dengan isi '.basename($zip).'.');

            // 4. Sesuaikan dengan versi aplikasi. Gagal di sini = peringatan: data hasil restore sudah tersimpan utuh.
            $laporkan('update', 91, 'Menyesuaikan database dengan versi aplikasi (app:update) ...');
            [$updateOk, $updatePesan] = $this->sesuaikan();
            $laporkan('update', 99, $updateOk ? 'Penyesuaian versi selesai.' : 'Penyesuaian versi belum berhasil: '.$updatePesan);

            return [
                'info' => $info,
                'server' => $server,
                'uji' => false,
                'cadangan' => $cadangan,
                'update_ok' => $updateOk,
                'update_pesan' => $updatePesan,
                'durasi' => round(microtime(true) - $mulai),
            ];
        } catch (Throwable $e) {
            $galat = $e instanceof RestoreGagal ? $e : $this->jelaskan($e, $tahap);
            $galat->berubah = $diubah;
            $this->catatLog($uji ? 'UJI RESTORE GAGAL' : 'RESTORE GAGAL', 'dari '.basename($zip).': '.$galat->judul.' — '
                .Str::limit(str_replace("\n", ' ', $galat->teknis ?: $galat->penjelasan), 250), $cadangan ? basename($cadangan) : '-');
            throw $galat;
        } finally {
            if ($turun) {
                $this->aplikasi('up');
            }
            if ($kunci) {
                flock($kunci, LOCK_UN);
                fclose($kunci);
            }
            if ($folderKerja !== false) {
                @chdir($folderKerja);
            }
        }
    }

    /**
     * Hapus isi lama + jalankan seluruh dump dalam satu transaksi. $simpan = false (uji) → selalu dibatalkan di akhir.
     * Gagal = rollback (database tidak berubah); galat dilempar sebagai RestoreGagal.
     */
    private function impor(string $zip, array $info, callable $lapor, bool $simpan = true): void
    {
        [$arsip, $entri, $ukuranSql] = $this->bukaZip($zip);
        $koneksi = DB::connection();
        $pdo = $koneksi->getPdo();
        $versi = (int) $pdo->query('show server_version_num')->fetchColumn();
        $this->pengaturanServer = array_flip($pdo->query('select name from pg_settings')->fetchAll(PDO::FETCH_COLUMN));
        $koneksi->beginTransaction();
        try {
            // lock_timeout baru ada sejak PostgreSQL 9.3.
            $batasKunci = isset($this->pengaturanServer['lock_timeout']);
            if ($batasKunci) {
                $pdo->exec("SET lock_timeout = '30s'");
            }
            try {
                $this->hapusIsiLama($pdo, $versi);
            } catch (Throwable $e) {
                throw $this->jelaskan($e, 'hapus');
            }
            if ($batasKunci) {
                $pdo->exec("SET lock_timeout = '0'");
            }
            $lapor(0, 'Isi lama dihapus (belum tersimpan), mengimpor data ...');

            $aliran = $this->aliran($arsip, $entri);
            $kepala = '';
            $terakhir = 0;
            $baris = 0;
            try {
                foreach ($this->urai($aliran, $kepala) as $p) {
                    try {
                        if ($p[0] === 'sql') {
                            $sql = $this->periksaPernyataan($p[1]);
                            if ($sql !== null && ($sql = $this->sesuaikanVersi($sql, $versi)) !== null) {
                                $pdo->exec($sql);
                            }
                        } elseif ($p[0] === 'copy') {
                            if ($p[3] && !$pdo->pgsqlCopyFromArray($p[1], $p[3], "\t", '\\\\N', $p[2])) {
                                throw new RuntimeException('Data tabel '.$p[1].' gagal dimasukkan.');
                            }
                            $baris += count($p[3]);
                        }
                    } catch (Throwable $e) {
                        throw $this->jelaskan($e, 'impor', $this->nomorBaris, $p[0] === 'sql' ? $p[1] : 'COPY '.$p[1]);
                    }
                    if (microtime(true) - $terakhir > 1) {
                        $terakhir = microtime(true);
                        $persen = $ukuranSql > 0 ? (int) floor(100 * $this->dibaca / $ukuranSql) : 0;
                        $lapor($persen, 'Mengimpor ... '.$persen.'% ('.number_format($baris, 0, ',', '.').' dari '.number_format($info['baris'], 0, ',', '.').' baris data)');
                    }
                }
            } finally {
                fclose($aliran);
            }

            // to_regclass baru ada sejak 9.4 — pakai katalog langsung.
            $ada = $pdo->prepare('select count(*) from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = ? and c.relname = ?');
            $kurang = array_values(array_filter(self::TABEL_INTI, function ($t) use ($ada) {
                $ada->execute(explode('.', $t, 2));
                return (int) $ada->fetchColumn() === 0;
            }));
            if ($kurang) {
                throw new RestoreGagal('Hasil restore tidak lengkap', 'Tabel '.implode(', ', $kurang).' tidak terbentuk dari berkas ini.', ['Pakai berkas backup lain.']);
            }
            if ((int) $pdo->query('select count(*) from public.users')->fetchColumn() === 0) {
                throw new RestoreGagal('Berkas tidak berisi pengguna', 'Tabel users di berkas ini kosong, sehingga tidak ada yang bisa login setelah restore.', ['Pakai berkas backup lain.']);
            }
            if ($simpan) {
                $lapor(100, 'Impor selesai ('.number_format($baris, 0, ',', '.').' baris data), menyimpan ...');
                $koneksi->commit();
            } else {
                $lapor(100, 'Impor uji selesai ('.number_format($baris, 0, ',', '.').' baris data), membatalkan semua perubahan ...');
                $koneksi->rollBack(0);
            }
        } catch (Throwable $e) {
            try {
                $koneksi->rollBack(0);
            } catch (Throwable) {
                // Koneksi putus: PostgreSQL sendiri membatalkan transaksi yang belum di-commit.
            }
            throw $e instanceof RestoreGagal ? $e : $this->jelaskan($e, 'impor', $this->nomorBaris);
        } finally {
            $arsip->close();
            // search_path/SET dari dump berlaku untuk sesi ini; mulai sesi baru yang bersih.
            DB::purge();
        }
    }

    /**
     * Hapus semua skema aplikasi (kecuali public) dan semua objek di public, selain milik extension.
     * Hanya memakai katalog yang ada sejak PostgreSQL 9.1 (tanpa regnamespace/prokind).
     */
    private function hapusIsiLama(PDO $pdo, int $versi): void
    {
        $bukanExtension = "not exists (select 1 from pg_depend d where d.objid = %s and d.deptype = 'e')";
        $public = "(select oid from pg_namespace where nspname = 'public')";
        $skema = $pdo->query("
            select quote_ident(nspname) from pg_namespace
            where nspname not in ('pg_catalog', 'information_schema', 'public') and nspname not like 'pg\\_%'
              and ".sprintf($bukanExtension, 'oid'))->fetchAll(PDO::FETCH_COLUMN);
        foreach ($skema as $s) {
            $pdo->exec("DROP SCHEMA {$s} CASCADE");
        }
        $jenis = ['v' => 'VIEW', 'm' => 'MATERIALIZED VIEW', 'r' => 'TABLE', 'p' => 'TABLE', 'f' => 'FOREIGN TABLE', 'S' => 'SEQUENCE'];
        foreach ($jenis as $kind => $sebutan) {
            $nama = $pdo->query("
                select 'public.'||quote_ident(c.relname) from pg_class c
                where c.relnamespace = {$public} and c.relkind = '{$kind}' and ".sprintf($bukanExtension, 'c.oid'))->fetchAll(PDO::FETCH_COLUMN);
            foreach ($nama as $n) {
                $pdo->exec("DROP {$sebutan} IF EXISTS {$n} CASCADE");
            }
        }
        $jenisFungsi = $versi >= 110000
            ? "case p.prokind when 'p' then 'PROCEDURE' when 'a' then 'AGGREGATE' else 'FUNCTION' end"
            : "case when p.proisagg then 'AGGREGATE' else 'FUNCTION' end";
        $fungsi = $pdo->query("
            select {$jenisFungsi}||' public.'||quote_ident(p.proname)||'('||pg_get_function_identity_arguments(p.oid)||')'
            from pg_proc p where p.pronamespace = {$public} and ".sprintf($bukanExtension, 'p.oid'))->fetchAll(PDO::FETCH_COLUMN);
        foreach ($fungsi as $f) {
            $pdo->exec("DROP {$f} CASCADE");
        }
        $tipe = $pdo->query("
            select case t.typtype when 'd' then 'DOMAIN' else 'TYPE' end||' public.'||quote_ident(t.typname)
            from pg_type t
            where t.typnamespace = {$public} and t.typtype in ('e', 'd', 'r', 'c')
              and (t.typtype <> 'c' or (select c.relkind from pg_class c where c.oid = t.typrelid) = 'c')
              and ".sprintf($bukanExtension, 't.oid'))->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tipe as $t) {
            $pdo->exec("DROP {$t} IF EXISTS CASCADE");
        }
    }

    /**
     * Sesuaikan pernyataan dump dengan versi server tujuan (berkas dari PostgreSQL baru → server lama):
     * - SET pengaturan yang tidak dikenal server (lock_timeout < 9.3, idle_in_transaction_session_timeout < 9.6,
     *   transaction_timeout < 17, default_with_oids >= 12, dll) dilewati — hanya memengaruhi sesi restore ini.
     * - CREATE SCHEMA IF NOT EXISTS (9.3+) → CREATE SCHEMA (skema lama sudah dihapus).
     * - CREATE SEQUENCE ... AS integer (10+) → tanpa AS (bawaan bigint, nilai tetap sama).
     * Kembalikan null bila pernyataan dilewati.
     */
    private function sesuaikanVersi(string $sql, int $versi): ?string
    {
        if (preg_match('/^\s*SET\s+(?:SESSION\s+)?([a-z_][a-z0-9_]*)\s*(?:=|\bTO\b)/i', $sql, $m)
            && !isset($this->pengaturanServer[strtolower($m[1])])) {
            return null;
        }
        if ($versi < 90300 && preg_match('/^\s*CREATE\s+SCHEMA\s+IF\s+NOT\s+EXISTS\s+(\S+?)\s*;?\s*$/i', $sql, $m)) {
            return strtolower(trim($m[1], '"')) === 'public' ? null : 'CREATE SCHEMA '.$m[1];
        }
        if ($versi < 100000 && preg_match('/^\s*CREATE\s+SEQUENCE\s/i', $sql)) {
            return preg_replace('/\s+AS\s+(?:smallint|integer|bigint)\b/i', '', $sql, 1);
        }

        return $sql;
    }

    /** Fitur PostgreSQL baru yang dipakai satu pernyataan: [keterangan => server_version_num minimal]. */
    private function fiturBaru(string $sql): array
    {
        $fitur = [];
        if (preg_match('/^\s*CREATE\s+(?:UNLOGGED\s+)?TABLE\s/i', $sql)) {
            if (preg_match('/\bAS\s+IDENTITY\b/i', $sql)) {
                $fitur['kolom IDENTITY'] = 100000;
            }
            if (preg_match('/\bGENERATED\s+ALWAYS\s+AS\s*\(.*\)\s*STORED\b/is', $sql)) {
                $fitur['kolom GENERATED'] = 120000;
            }
            if (preg_match('/\bPARTITION\s+(?:BY|OF)\b/i', $sql)) {
                $fitur['tabel partisi'] = 100000;
            }
            if (preg_match('/\sjsonb\b/i', $sql)) {
                $fitur['tipe data jsonb'] = 90400;
            }
        }
        if (preg_match('/^\s*CREATE\s+(?:UNIQUE\s+)?INDEX\s.*\)\s*INCLUDE\s*\(/is', $sql)) {
            $fitur['indeks INCLUDE'] = 110000;
        }
        if (preg_match('/^\s*CREATE\s+MATERIALIZED\s+VIEW\s/i', $sql)) {
            $fitur['materialized view'] = 90300;
        }

        return $fitur;
    }

    /** 90224 → "9.2", 120005 → "12". */
    private function versiTeks(int $nomor): string
    {
        return $nomor >= 100000 ? (string) intdiv($nomor, 10000) : intdiv($nomor, 10000).'.'.intdiv($nomor % 10000, 100);
    }

    /**
     * Ubah galat apa pun menjadi penjelasan yang bisa dibaca admin. $tahap: periksa | backup | hapus | impor | lainnya.
     */
    public function jelaskan(Throwable $e, string $tahap, ?int $baris = null, ?string $pernyataan = null): RestoreGagal
    {
        if ($e instanceof RestoreGagal) {
            return $e;
        }
        $asli = trim($e->getMessage());
        $kecil = strtolower($asli);
        $teknisPdo = $e instanceof \PDOException || str_contains($asli, 'SQLSTATE');
        $teknis = $teknisPdo
            ? trim($asli.($baris ? "\n(baris {$baris} berkas SQL".($pernyataan ? ': '.Str::limit(preg_replace('/\s+/', ' ', $pernyataan), 160) : '').')' : ''))
            : ($tahap === 'backup' ? $asli : '');
        $versiServer = '';
        try {
            $versiServer = ' (PostgreSQL '.DB::connection()->getPdo()->query('show server_version')->fetchColumn().')';
        } catch (Throwable) {
            // koneksi putus
        }
        $laporkan = 'Bila masih gagal, salin "Detail teknis" di bawah dan kirim ke pengembang / teknisi.';

        $pola = [
            // Koneksi dulu: "database ... does not exist" bukan masalah isi berkas.
            [['password authentication failed', 'no pg_hba.conf entry', 'role "'], 'Tidak bisa masuk ke server database',
                'Nama pengguna / password database di file .env (DB_USERNAME, DB_PASSWORD) ditolak server PostgreSQL.',
                ['Periksa DB_USERNAME dan DB_PASSWORD di file .env e-Rapor, lalu jalankan: php artisan config:clear', $laporkan]],
            [['sqlstate[08', 'connection to server', 'could not connect', 'server closed the connection', 'terminating connection',
                'connection refused', 'no connection to the server'], 'Koneksi ke database gagal atau terputus',
                'e-Rapor tidak bisa terhubung ke PostgreSQL, atau koneksi terputus di tengah proses. Database tidak diubah.',
                ['Pastikan layanan PostgreSQL berjalan dan DB_HOST, DB_PORT, DB_DATABASE di file .env benar.',
                    'Setelah mengubah .env jalankan: php artisan config:clear', $laporkan]],
            [['unrecognized configuration parameter'], 'Server database tidak mengenal pengaturan di berkas backup',
                'Server database'.$versiServer.' lebih lama dari server tempat backup dibuat, sehingga ada pengaturan yang tidak dikenalnya.',
                ['Pastikan e-Rapor sudah versi terbaru (git pull), lalu ulangi — pengaturan yang tidak dikenal kini dilewati otomatis.', 'Disarankan memperbarui PostgreSQL ke versi 12 atau lebih baru.', $laporkan]],
            [['syntax error', 'feature not supported', 'type "', 'function ', 'does not exist'], 'Isi backup memakai fitur yang tidak dimiliki server ini',
                'Berkas kemungkinan dibuat dari PostgreSQL yang lebih baru daripada server ini'.$versiServer.'.',
                ['Klik "Uji Restore" untuk berkas lain, atau buat backup dari server dengan versi PostgreSQL yang sama.', 'Disarankan memperbarui PostgreSQL ke versi 12 atau lebih baru.', $laporkan]],
            [['permission denied', 'must be owner', 'must be superuser'], 'Akun database tidak punya izin yang cukup',
                'Akun yang dipakai e-Rapor (DB_USERNAME di file .env) tidak boleh menghapus/membuat sebagian tabel atau skema.',
                ['Isi DB_USERNAME di .env dengan pemilik database (biasanya postgres), lalu ulangi.', $laporkan]],
            [['lock timeout', 'lock_timeout', 'deadlock'], 'Database sedang dipakai proses lain',
                'Ada proses lain (mis. sinkron Dapodik, antrean, atau aplikasi lain) yang sedang memakai tabel, sehingga tabel lama tidak bisa diganti.',
                ['Tutup aplikasi sinkron / proses lain yang memakai database, tunggu sebentar, lalu ulangi.']],
            [['duplicate key', 'violates'], 'Isi berkas backup tidak konsisten',
                'Berkas berisi data ganda atau relasi antartabel yang tidak cocok, kemungkinan berkas rusak atau dibuat saat data sedang berubah.',
                ['Pakai berkas backup lain (mis. yang lebih baru), atau unduh/unggah ulang berkasnya.', $laporkan]],
            [['no space left', 'could not extend file', 'disk full'], 'Ruang disk server penuh',
                'Penyimpanan server tidak cukup untuk menampung database hasil restore.',
                ['Kosongkan ruang disk (mis. hapus berkas backup lama di daftar), lalu ulangi.']],
            [['out of memory'], 'Memori server tidak cukup', 'Server kehabisan memori saat restore.',
                ['Tutup aplikasi lain di server, lalu ulangi.', $laporkan]],
            [['restore lain sedang berjalan'], 'Restore lain sedang berjalan', 'Hanya satu restore yang boleh berjalan dalam satu waktu.',
                ['Tunggu restore yang sedang berjalan selesai, lalu muat ulang halaman ini.']],
            [['terpotong', 'tidak lengkap', 'zip rusak', 'bukan zip', 'tidak bisa dibaca', 'kosong (0 byte)'], 'Berkas backup rusak atau tidak lengkap',
                $teknisPdo ? 'Berkas tidak bisa dibaca sampai selesai.' : $asli,
                ['Unduh ulang berkas backup dari sumbernya, lalu unggah ulang.']],
            [['bukan backup database e-rapor', 'tidak berisi dump', 'lebih dari satu dump'], 'Berkas bukan backup database e-Rapor',
                $asli, ['Pakai berkas ZIP hasil tombol "Proses Backup" e-Rapor (berisi folder db-dumps).']],
            [['tidak diizinkan', 'tidak didukung'], 'Berkas berisi perintah yang tidak diizinkan',
                $asli.' Demi keamanan server, restore hanya menjalankan perintah pembuatan tabel dan data.',
                ['Pakai berkas hasil Backup e-Rapor atau pg_dump biasa.', $laporkan]],
        ];
        foreach ($pola as [$kata, $judul, $penjelasan, $saran]) {
            foreach ($kata as $k) {
                if (str_contains($kecil, $k)) {
                    return new RestoreGagal($judul, $penjelasan, $saran, $teknis, false, $e);
                }
            }
        }

        return match ($tahap) {
            'periksa' => new RestoreGagal('Berkas tidak bisa dipakai untuk restore', $teknisPdo ? 'Berkas tidak lolos pemeriksaan.' : $asli,
                ['Pakai berkas backup lain.'], $teknis, false, $e),
            'backup' => new RestoreGagal('Backup database sekarang gagal',
                'Restore dihentikan sebelum database disentuh, karena backup pengaman tidak bisa dibuat.',
                ['Periksa ruang disk server, lalu ulangi.', 'Bila yakin, ulangi dengan pilihan "Backup database sekarang dulu" dimatikan (data sekarang tidak bisa dikembalikan).', $laporkan],
                $teknis, false, $e),
            'hapus', 'impor' => new RestoreGagal('Restore gagal saat mengganti isi database',
                'Ada perintah di berkas backup yang ditolak server database'.$versiServer.'.',
                ['Klik "Uji Restore" untuk berkas lain, atau buat backup baru dari server asal.', $laporkan], $teknis ?: $asli, false, $e),
            default => new RestoreGagal('Restore gagal', $teknisPdo ? 'Terjadi galat di server database.' : $asli, [$laporkan], $teknis, false, $e),
        };
    }

    /** app:update tanpa backup; migrasi tanpa pertanyaan karena restore sudah dikonfirmasi. */
    private function sesuaikan(): array
    {
        try {
            $kode = Artisan::call('app:update', ['--db-lewat' => true, '--paksa' => true, '--no-interaction' => true]);
            if ($kode === 0) {
                return [true, ''];
            }
            // Alasan singkat dari baris terakhir update.log: "[waktu] GAGAL | 8.0.4 -> 8.0.5 | Langkah: pesan".
            $alasan = 'app:update berakhir dengan kode '.$kode;
            $log = @file(storage_path('logs/update.log'), FILE_IGNORE_NEW_LINES) ?: [];
            if (preg_match('/\] (?:GAGAL|DIBATALKAN) \| [^|]* \| (.+)$/', (string) end($log), $m)) {
                $alasan = trim($m[1]);
            }

            return [false, Str::limit($alasan, 300).'. Data hasil restore tetap utuh (perubahan app:update dibatalkan); jalankan `php artisan app:update` di server.'];
        } catch (Throwable $e) {
            return [false, Str::limit($e->getMessage(), 400).' — data hasil restore tetap utuh; jalankan `php artisan app:update` di server.'];
        }
    }

    // ------------------------------------------------------------------------------------------------------------
    // Pengurai dump SQL
    // ------------------------------------------------------------------------------------------------------------

    /**
     * Urai dump format plain secara mengalir (berkas besar tidak dimuat ke memori). Menghasilkan:
     *   ['sql', pernyataan]                           — pernyataan lengkap (tanpa komentar baris)
     *   ['copy', tabel, kolom|null, baris[]]          — data COPY ... FROM stdin, per BARIS_PER_KIRIM baris
     * Memperhitungkan string '...', E'...', identifier "...", $tag$...$tag$, komentar -- dan /* *\/.
     * Perintah psql (\restrict, \unrestrict) dilewati; perintah psql lain ditolak.
     * $kepala diisi komentar awal berkas (untuk mengenali pembuat dump).
     */
    private function urai($aliran, string &$kepala): Generator
    {
        $this->dibaca = 0;
        $this->nomorBaris = 0;
        $buf = '';
        $status = null; // null | "'" | 'E' | '"' | '/*' | '$tag$'
        $kedalaman = 0;
        $awalBerkas = true;
        while (($baris = fgets($aliran)) !== false) {
            $this->dibaca += strlen($baris);
            $this->nomorBaris++;
            if ($status === null && trim($buf) === '') {
                $rapi = trim($baris);
                if ($awalBerkas && (str_starts_with($rapi, '--') || $rapi === '')) {
                    if (strlen($kepala) < 4000) {
                        $kepala .= $rapi."\n";
                    }
                    continue;
                }
                $awalBerkas = false;
                if ($rapi === '' || str_starts_with($rapi, '--')) {
                    continue;
                }
                if ($rapi[0] === '\\') {
                    if (preg_match('/^\\\\(restrict|unrestrict)\b/', $rapi)) {
                        continue;
                    }
                    throw new RuntimeException('Berkas berisi perintah psql yang tidak didukung di baris '.$this->nomorBaris.': '.Str::limit($rapi, 60));
                }
            }
            $panjang = strlen($baris);
            $i = 0;
            $awal = 0;
            while ($i < $panjang) {
                $c = $baris[$i];
                if ($status === null) {
                    if ($c === '-' && ($baris[$i + 1] ?? '') === '-') {
                        $buf .= substr($baris, $awal, $i - $awal)."\n";
                        $awal = $panjang;
                        break;
                    }
                    if ($c === '/' && ($baris[$i + 1] ?? '') === '*') {
                        // Komentar blok dibuang dari teks pernyataan.
                        $buf .= substr($baris, $awal, $i - $awal).' ';
                        $status = '/*';
                        $kedalaman = 1;
                        $i += 2;
                        continue;
                    }
                    if ($c === "'") {
                        $sebelum = $i > 0 ? $baris[$i - 1] : '';
                        $sebelum2 = $i > 1 ? $baris[$i - 2] : '';
                        $status = (($sebelum === 'E' || $sebelum === 'e') && !preg_match('/[A-Za-z0-9_$]/', $sebelum2)) ? 'E' : "'";
                    } elseif ($c === '"') {
                        $status = '"';
                    } elseif ($c === '$' && ($i === 0 || !preg_match('/[A-Za-z0-9_$]/', $baris[$i - 1]))
                        && preg_match('/\G\$([A-Za-z_][A-Za-z0-9_]*)?\$/', $baris, $m, 0, $i)) {
                        $status = $m[0];
                        $i += strlen($m[0]);
                        continue;
                    } elseif ($c === ';') {
                        $buf .= substr($baris, $awal, $i + 1 - $awal);
                        $pernyataan = trim($buf);
                        $buf = '';
                        $awal = $i + 1;
                        if (preg_match('/^COPY\s+(\S+)\s*(?:\((.*)\))?\s+FROM\s+stdin\s*;$/is', $pernyataan, $m)) {
                            if (trim(substr($baris, $i + 1)) !== '') {
                                throw new RuntimeException('Format COPY tidak dikenali di baris '.$this->nomorBaris.'.');
                            }
                            yield from $this->bacaCopy($aliran, $m[1], isset($m[2]) && trim($m[2]) !== '' ? trim($m[2]) : null);
                            $awal = $panjang;
                            break;
                        }
                        yield ['sql', $pernyataan];
                    }
                } elseif ($status === "'" || $status === '"') {
                    if ($c === $status) {
                        if (($baris[$i + 1] ?? '') === $status) {
                            $i += 2;
                            continue;
                        }
                        $status = null;
                    }
                } elseif ($status === 'E') {
                    if ($c === '\\') {
                        $i += 2;
                        continue;
                    }
                    if ($c === "'") {
                        if (($baris[$i + 1] ?? '') === "'") {
                            $i += 2;
                            continue;
                        }
                        $status = null;
                    }
                } elseif ($status === '/*') {
                    if ($c === '/' && ($baris[$i + 1] ?? '') === '*') {
                        $kedalaman++;
                        $i += 2;
                        continue;
                    }
                    if ($c === '*' && ($baris[$i + 1] ?? '') === '/') {
                        $i += 2;
                        if (--$kedalaman === 0) {
                            $status = null;
                            $awal = $i;
                        }
                        continue;
                    }
                } elseif ($c === '$' && substr_compare($baris, $status, $i, strlen($status)) === 0) {
                    $i += strlen($status);
                    $status = null;
                    continue;
                }
                $i++;
            }
            if ($status === '/*') {
                $awal = 0; // baris berikutnya dimulai di dalam komentar
            } elseif ($awal < $panjang) {
                $buf .= substr($baris, $awal);
            }
        }
        if ($status !== null || trim($buf) !== '') {
            throw new RuntimeException('Berkas SQL terpotong / tidak lengkap (pernyataan terakhir tidak selesai). Unggah ulang berkasnya.');
        }
    }

    /** Baca blok data COPY sampai baris "\." */
    private function bacaCopy($aliran, string $tabel, ?string $kolom): Generator
    {
        $kumpulan = [];
        while (($baris = fgets($aliran)) !== false) {
            $this->dibaca += strlen($baris);
            $this->nomorBaris++;
            if ($baris === "\\.\n" || $baris === "\\.\r\n" || $baris === '\\.') {
                if ($kumpulan) {
                    yield ['copy', $tabel, $kolom, $kumpulan];
                }

                return;
            }
            $kumpulan[] = $baris;
            if (count($kumpulan) >= self::BARIS_PER_KIRIM) {
                yield ['copy', $tabel, $kolom, $kumpulan];
                $kumpulan = [];
            }
        }
        throw new RuntimeException('Berkas SQL terpotong di tengah data tabel '.$tabel.'. Unggah ulang berkasnya.');
    }

    /**
     * Saring satu pernyataan: kembalikan SQL yang dijalankan, null bila dilewati (kepemilikan/hak akses — tidak
     * relevan & sering gagal di server lain), atau lempar galat bila jenisnya tidak diizinkan.
     */
    private function periksaPernyataan(string $sql): ?string
    {
        $awal = strtoupper(preg_replace('/\s+/', ' ', substr(ltrim($sql), 0, 160)));
        $lewati = ['GRANT ', 'REVOKE ', 'COMMENT ON EXTENSION ', 'ALTER DEFAULT PRIVILEGES', 'SET SESSION AUTHORIZATION', 'SET ROLE',
            'SET TRANSACTION_TIMEOUT', 'SET DEFAULT_TABLE_ACCESS_METHOD', 'SET DEFAULT_TABLESPACE', 'SET IDLE_IN_TRANSACTION_SESSION_TIMEOUT',
            'SET ROW_SECURITY', 'SET XMLOPTION', 'CREATE SCHEMA PUBLIC'];
        foreach ($lewati as $l) {
            if (str_starts_with($awal, $l)) {
                return null;
            }
        }
        if (str_starts_with($awal, 'ALTER ') && preg_match('/\sOWNER\s+TO\s+\S+\s*;?\s*$/i', $sql)) {
            return null;
        }
        if (preg_match(self::FUNGSI_TERLARANG, $sql, $m)) {
            throw new RuntimeException('Berkas berisi perintah yang tidak diizinkan ('.$m[1].') di sekitar baris '.$this->nomorBaris.'.');
        }
        if (str_starts_with($awal, 'CREATE SCHEMA ')) {
            return preg_replace('/^\s*CREATE\s+SCHEMA\s+(?!IF\s+NOT\s+EXISTS)/i', 'CREATE SCHEMA IF NOT EXISTS ', $sql);
        }
        if (str_starts_with($awal, 'CREATE EXTENSION ')) {
            if (!preg_match('/^CREATE EXTENSION (?:IF NOT EXISTS )?"?([\w-]+)"?/i', $awal, $m) || !in_array(strtolower($m[1]), self::EXTENSION_AMAN, true)) {
                throw new RuntimeException('Berkas meminta extension PostgreSQL yang tidak diizinkan: '.($m[1] ?? '?').'.');
            }

            return preg_replace('/^\s*CREATE\s+EXTENSION\s+(?!IF\s+NOT\s+EXISTS)/i', 'CREATE EXTENSION IF NOT EXISTS ', $sql);
        }
        $boleh = ['SET ', 'SELECT PG_CATALOG.SET_CONFIG(\'SEARCH_PATH\'', 'SELECT PG_CATALOG.SETVAL(', 'SELECT SETVAL(',
            'CREATE TABLE ', 'CREATE UNLOGGED TABLE ', 'CREATE SEQUENCE ', 'CREATE INDEX ', 'CREATE UNIQUE INDEX ',
            'CREATE VIEW ', 'CREATE OR REPLACE VIEW ', 'CREATE MATERIALIZED VIEW ', 'CREATE TYPE ', 'CREATE DOMAIN ',
            'ALTER TABLE ', 'ALTER SEQUENCE ', 'ALTER INDEX ', 'ALTER VIEW ', 'ALTER MATERIALIZED VIEW ', 'COMMENT ON ',
            'REFRESH MATERIALIZED VIEW '];
        foreach ($boleh as $b) {
            if (str_starts_with($awal, $b)) {
                if ($b === 'SET ' && !preg_match('/^SET [A-Z_.]+ (=|TO) /', $awal)) {
                    break;
                }

                return $sql;
            }
        }
        throw new RuntimeException('Berkas berisi pernyataan yang tidak didukung untuk restore di sekitar baris '.$this->nomorBaris.': '.Str::limit(preg_replace('/\s+/', ' ', $sql), 80));
    }

    // ------------------------------------------------------------------------------------------------------------
    // Pembantu
    // ------------------------------------------------------------------------------------------------------------

    /** @return array{0: ZipArchive, 1: string, 2: int} arsip terbuka, nama entri .sql, ukuran entri */
    private function bukaZip(string $zip): array
    {
        if (!is_file($zip)) {
            throw new RuntimeException('Berkas tidak ditemukan: '.basename($zip));
        }
        $arsip = new ZipArchive();
        if ($arsip->open($zip, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Berkas ZIP rusak atau bukan ZIP: '.basename($zip));
        }
        $dump = [];
        for ($i = 0; $i < $arsip->numFiles; $i++) {
            $st = $arsip->statIndex($i);
            if ($st && preg_match('/\.sql$/i', $st['name'])) {
                $dump[$st['name']] = (int) $st['size'];
            }
        }
        if (count($dump) !== 1) {
            $arsip->close();
            throw new RuntimeException(count($dump) === 0
                ? 'ZIP tidak berisi dump database (.sql). Gunakan berkas hasil Backup e-Rapor (berisi db-dumps/....sql).'
                : 'ZIP berisi lebih dari satu dump .sql ('.implode(', ', array_keys($dump)).'); tidak jelas mana yang dipulihkan.');
        }
        $entri = array_key_first($dump);
        if ($dump[$entri] === 0) {
            $arsip->close();
            throw new RuntimeException('Dump database di dalam ZIP kosong (0 byte).');
        }

        return [$arsip, $entri, $dump[$entri]];
    }

    /** @return resource */
    private function aliran(ZipArchive $arsip, string $entri)
    {
        $aliran = $arsip->getStream($entri);
        if (!$aliran) {
            throw new RuntimeException('Dump '.$entri.' di dalam ZIP tidak bisa dibaca (berkas rusak?).');
        }

        return $aliran;
    }

    /** "public"."users" / public.users → public.users */
    private function namaBaku(string $nama): string
    {
        return strtolower(str_replace('"', '', $nama));
    }

    /** Hanya satu restore sekaligus. Kunci berkas lepas sendiri bila proses mati. @return resource */
    private function kunci()
    {
        $berkas = storage_path('app/restore.lock');
        $h = fopen($berkas, 'c');
        if (!$h || !flock($h, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Restore lain sedang berjalan. Tunggu sampai selesai.');
        }

        return $h;
    }

    /**
     * Penanda "mode pemeliharaan ini dipasang oleh restore". Bila proses restore mati di tengah jalan (mis. PHP-FPM
     * request_terminate_timeout), `up` di blok finally tidak pernah jalan; halaman status lalu membuka kembali aplikasi
     * hanya bila penanda ini ada (bukan pemeliharaan yang dipasang app:update atau admin).
     */
    public static function penandaTurun(): string
    {
        return storage_path('app/restore-down');
    }

    private function aplikasi(string $mode): bool
    {
        try {
            $ok = Artisan::call($mode, $mode === 'down' ? ['--retry' => 60] : []) === 0;
            if ($mode === 'down' && $ok) {
                @file_put_contents(self::penandaTurun(), (string) time());
            } elseif ($mode === 'up') {
                @unlink(self::penandaTurun());
            }

            return $ok;
        } catch (Throwable $e) {
            Log::warning("restore: `{$mode}` gagal", ['error' => $e->getMessage()]);

            return false;
        }
    }

    private function catatLog(string $status, string $keterangan, string $backup): void
    {
        @file_put_contents(storage_path('logs/update.log'), sprintf("[%s] %s | %s | backup: %s\n",
            now()->format('Y-m-d H:i:s'), $status, $keterangan, $backup), FILE_APPEND);
    }

    private function ukuran(int $byte): string
    {
        return number_format($byte / 1048576, 1, ',', '.').' MB';
    }
}
