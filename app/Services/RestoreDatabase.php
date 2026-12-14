<?php

namespace App\Services;

use Generator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDO;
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

    // ------------------------------------------------------------------------------------------------------------
    // Pemeriksaan berkas (tanpa menyentuh database)
    // ------------------------------------------------------------------------------------------------------------

    /**
     * Periksa berkas ZIP backup. Melempar RuntimeException berisi alasan yang bisa dibaca admin bila tidak layak.
     * Mengembalikan ringkasan: nama, ukuran_zip, sql, ukuran_sql, db_asal, pembuat, dibuat, tabel, baris.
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
            ];
            $tabel = [];
            $aliran = $this->aliran($arsip, $entri);
            $kepala = '';
            $terakhir = 0;
            try {
                foreach ($this->urai($aliran, $kepala) as $p) {
                    if ($p[0] === 'sql') {
                        $sql = $this->periksaPernyataan($p[1]);
                        if ($sql !== null && preg_match('/^CREATE\s+(?:UNLOGGED\s+)?TABLE\s+(\S+)/i', $sql, $m)) {
                            $tabel[] = $this->namaBaku($m[1]);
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

    // ------------------------------------------------------------------------------------------------------------
    // Restore
    // ------------------------------------------------------------------------------------------------------------

    /**
     * Restore database dari $zip.
     *
     * $lapor(string $tahap, int $persen, string $pesan) dipanggil di setiap tahap dan berkala selama impor.
     * Mengembalikan: info (hasil periksa), cadangan (path backup sebelum restore | null), update_ok (bool),
     * update_pesan (string), durasi (detik).
     * Melempar RuntimeException bila gagal; pesannya menyebut apakah database berubah atau tidak.
     */
    public function jalankan(string $zip, bool $backupDulu, callable $lapor): array
    {
        $mulai = microtime(true);
        $kunci = $this->kunci();
        $cadangan = $this->cadangan = null;
        $turun = false;
        $diubah = false;
        // Seeder bawaan membaca 'database/data/...json' (path relatif): dari web folder kerja PHP adalah public/.
        $folderKerja = getcwd();
        @chdir(base_path());
        try {
            // 1. Periksa berkas — database belum disentuh.
            $lapor('periksa', 1, 'Memeriksa berkas '.basename($zip).' ...');
            $info = $this->periksa($zip, fn (int $p) => $lapor('periksa', 1 + (int) ($p * 0.09), 'Memeriksa isi berkas ... '.$p.'%'));
            $lapor('periksa', 10, 'Berkas layak: '.$info['tabel'].' tabel, '.number_format($info['baris'], 0, ',', '.').' baris data ('.$info['pembuat'].', '.$info['dibuat'].').');

            // Mode pemeliharaan: tidak ada yang mengubah data antara backup dan restore.
            $turun = $this->aplikasi('down');

            // 2. Backup database sekarang.
            if ($backupDulu) {
                $lapor('backup', 12, 'Membackup database sekarang (sebelum restore), mohon tunggu ...');
                try {
                    $hasil = app(BackupDatabase::class)->jalankan();
                } catch (Throwable $e) {
                    throw new RuntimeException("Backup database sekarang GAGAL, restore dibatalkan. Database TIDAK diubah.\n".$e->getMessage(), 0, $e);
                }
                $cadangan = $this->cadangan = $hasil['berkas'];
                $this->catatLog('SEBELUM RESTORE', 'akan dipulihkan dari '.basename($zip), basename($cadangan));
                $lapor('backup', 30, 'Backup tersimpan: '.basename($cadangan).' ('.$this->ukuran($hasil['ukuran']).').');
            } else {
                $lapor('backup', 30, 'Backup database sekarang DILEWATI atas permintaan.');
            }

            // 3. Hapus isi lama + impor, satu transaksi.
            $lapor('impor', 31, 'Mengganti isi database (satu transaksi; bila gagal semua dibatalkan) ...');
            $this->impor($zip, $info, fn (int $p, string $pesan) => $lapor('impor', 31 + (int) ($p * 0.59), $pesan));
            $diubah = true;
            $this->catatLog('RESTORE', 'dari '.basename($zip).' ('.$info['dibuat'].')', $cadangan ? basename($cadangan) : '-');
            $lapor('impor', 90, 'Database berhasil diganti dengan isi '.basename($zip).'.');

            // 4. Sesuaikan dengan versi aplikasi. Gagal di sini = peringatan: data hasil restore sudah tersimpan utuh.
            $lapor('update', 91, 'Menyesuaikan database dengan versi aplikasi (app:update) ...');
            [$updateOk, $updatePesan] = $this->sesuaikan();
            $lapor('update', 99, $updateOk ? 'Penyesuaian versi selesai.' : 'Penyesuaian versi belum berhasil: '.$updatePesan);

            return [
                'info' => $info,
                'cadangan' => $cadangan,
                'update_ok' => $updateOk,
                'update_pesan' => $updatePesan,
                'durasi' => round(microtime(true) - $mulai),
            ];
        } catch (Throwable $e) {
            $pesan = $e->getMessage();
            if (!$diubah && !Str::contains($pesan, ['TIDAK diubah', 'tidak ada yang berubah'])) {
                $pesan .= "\nDatabase TIDAK diubah.";
            }
            $this->catatLog('RESTORE GAGAL', 'dari '.basename($zip).': '.Str::limit(str_replace("\n", ' ', $pesan), 300), $cadangan ? basename($cadangan) : '-');
            throw new RuntimeException($pesan, 0, $e);
        } finally {
            if ($turun) {
                $this->aplikasi('up');
            }
            flock($kunci, LOCK_UN);
            fclose($kunci);
            if ($folderKerja !== false) {
                @chdir($folderKerja);
            }
        }
    }

    /** Hapus isi lama + jalankan seluruh dump dalam satu transaksi. Gagal = rollback (database tidak berubah). */
    private function impor(string $zip, array $info, callable $lapor): void
    {
        [$arsip, $entri, $ukuranSql] = $this->bukaZip($zip);
        $koneksi = DB::connection();
        $pdo = $koneksi->getPdo();
        $koneksi->beginTransaction();
        try {
            $pdo->exec("SET lock_timeout = '30s'");
            try {
                $this->hapusIsiLama($pdo);
            } catch (Throwable $e) {
                throw new RuntimeException('Tabel lama tidak bisa dihapus (mungkin sedang dipakai proses lain, coba lagi): '.$this->ringkasGalat($e), 0, $e);
            }
            $pdo->exec("SET lock_timeout = '0'");
            $lapor(0, 'Isi lama dihapus (belum tersimpan), mengimpor data ...');

            $aliran = $this->aliran($arsip, $entri);
            $kepala = '';
            $terakhir = 0;
            $baris = 0;
            try {
                foreach ($this->urai($aliran, $kepala) as $p) {
                    try {
                        if ($p[0] === 'sql') {
                            if (($sql = $this->periksaPernyataan($p[1])) !== null) {
                                $pdo->exec($sql);
                            }
                        } elseif ($p[0] === 'copy') {
                            if ($p[3] && !$pdo->pgsqlCopyFromArray($p[1], $p[3], "\t", '\\\\N', $p[2])) {
                                throw new RuntimeException('Data tabel '.$p[1].' gagal dimasukkan.');
                            }
                            $baris += count($p[3]);
                        }
                    } catch (Throwable $e) {
                        throw new RuntimeException('Gagal di baris '.$this->nomorBaris.' berkas SQL: '.$this->ringkasGalat($e), 0, $e);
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

            $kurang = array_values(array_filter(self::TABEL_INTI, fn ($t) => $pdo->query('select to_regclass('.$pdo->quote($t).')')->fetchColumn() === null));
            if ($kurang) {
                throw new RuntimeException('Hasil restore tidak lengkap: tabel '.implode(', ', $kurang).' tidak terbentuk.');
            }
            if ((int) $pdo->query('select count(*) from public.users')->fetchColumn() === 0) {
                throw new RuntimeException('Hasil restore tidak berisi pengguna (tabel users kosong) — tidak ada yang bisa login.');
            }
            $lapor(100, 'Impor selesai ('.number_format($baris, 0, ',', '.').' baris data), menyimpan ...');
            $koneksi->commit();
        } catch (Throwable $e) {
            try {
                $koneksi->rollBack(0);
            } catch (Throwable) {
                // Koneksi putus: PostgreSQL sendiri membatalkan transaksi yang belum di-commit.
            }
            throw new RuntimeException("Restore GAGAL dan DIBATALKAN — database kembali seperti sebelum restore (tidak ada yang berubah).\n".$e->getMessage(), 0, $e);
        } finally {
            $arsip->close();
            // search_path/SET dari dump berlaku untuk sesi ini; mulai sesi baru yang bersih.
            DB::purge();
        }
    }

    /** Hapus semua skema aplikasi (kecuali public) dan semua objek di public, selain milik extension. */
    private function hapusIsiLama(PDO $pdo): void
    {
        $bukanExtension = "not exists (select 1 from pg_depend d where d.objid = %s and d.deptype = 'e')";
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
                where c.relnamespace = 'public'::regnamespace and c.relkind = '{$kind}' and ".sprintf($bukanExtension, 'c.oid'))->fetchAll(PDO::FETCH_COLUMN);
            foreach ($nama as $n) {
                $pdo->exec("DROP {$sebutan} IF EXISTS {$n} CASCADE");
            }
        }
        $fungsi = $pdo->query("
            select case p.prokind when 'p' then 'PROCEDURE' when 'a' then 'AGGREGATE' else 'FUNCTION' end
                   ||' public.'||quote_ident(p.proname)||'('||pg_get_function_identity_arguments(p.oid)||')'
            from pg_proc p where p.pronamespace = 'public'::regnamespace and ".sprintf($bukanExtension, 'p.oid'))->fetchAll(PDO::FETCH_COLUMN);
        foreach ($fungsi as $f) {
            $pdo->exec("DROP {$f} CASCADE");
        }
        $tipe = $pdo->query("
            select case t.typtype when 'd' then 'DOMAIN' else 'TYPE' end||' public.'||quote_ident(t.typname)
            from pg_type t
            where t.typnamespace = 'public'::regnamespace and t.typtype in ('e', 'd', 'r', 'c')
              and (t.typtype <> 'c' or (select c.relkind from pg_class c where c.oid = t.typrelid) = 'c')
              and ".sprintf($bukanExtension, 't.oid'))->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tipe as $t) {
            $pdo->exec("DROP {$t} IF EXISTS CASCADE");
        }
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

    private function aplikasi(string $mode): bool
    {
        try {
            return Artisan::call($mode, $mode === 'down' ? ['--retry' => 60] : []) === 0;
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

    private function ringkasGalat(Throwable $e): string
    {
        $pesan = $e->getMessage();
        // PDOException: "SQLSTATE[...]: ...: 7 ERROR:  pesan\nLINE 1: ..." → ambil inti pesannya.
        if (preg_match('/ERROR:\s+(.+?)(?:\n|$)/', $pesan, $m)) {
            $pesan = $m[1];
        }

        return Str::limit(trim($pesan), 300);
    }

    private function ukuran(int $byte): string
    {
        return number_format($byte / 1048576, 1, ',', '.').' MB';
    }
}
