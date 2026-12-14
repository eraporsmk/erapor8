<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use App\Models\Setting;
use App\Models\Semester;
use App\Models\Role;
use App\Models\User;
use App\Models\Team;
use App\Models\Permission;
use App\Models\Kelompok;
use App\Services\BackupDatabase;
use RuntimeException;
use Throwable;
use File;

/**
 * Memperbaharui e-Rapor SMK setelah `git pull`, berlapis pengaman supaya database TIDAK PERNAH kosong karena update:
 *
 * 1. Pemeriksaan awal: koneksi database, e-Rapor sudah terpasang, folder storage bisa ditulis.
 * 2. BACKUP database otomatis (pg_dump, atau backup PHP bila pg_dump tidak tersedia) — Windows & Linux. Backup gagal
 *    → update dihentikan sebelum database disentuh. Lewati backup hanya dengan --db-lewat.
 * 3. Semua perubahan database (semester, peran, migrasi, data referensi) dalam SATU transaksi PostgreSQL. Gagal di
 *    langkah mana pun → semua dibatalkan (rollback), database kembali seperti sebelum update.
 * 4. Jumlah baris setiap tabel dihitung sebelum & sesudah. Update tidak pernah mengurangi data: bila ada tabel yang
 *    berkurang, update dianggap gagal dan di-rollback. Contoh nyata: v8.0.5 resmi menjalankan PekerjaanSeeder berisi
 *    TRUNCATE ... CASCADE → peserta_didik, users, anggota_rombel & nilai ikut kosong TANPA error.
 * 5. Selama update aplikasi dalam mode pemeliharaan (tidak ada input nilai di tengah proses).
 *
 * --uji      : jalankan seluruh update lalu SELALU rollback (tanpa backup, tidak ada yang tersimpan).
 * --db-lewat : update tanpa backup (tetap dilindungi transaksi & rollback).
 *
 * Riwayat setiap update dicatat di storage/logs/update.log.
 */
class Update extends Command
{
    protected $signature = 'app:update
        {--uji : Coba update TANPA menyimpan: semua langkah dijalankan lalu dibatalkan (database tidak berubah)}
        {--db-lewat : Update TANPA backup database (tidak disarankan; tetap dilindungi rollback)}
        {--paksa : Jalankan migrasi tanpa pertanyaan di APP_ENV=production (dipakai restore lewat web)}';

    protected $description = 'Update e-Rapor dengan aman: backup database otomatis, rollback bila gagal. Opsi: --uji (coba tanpa menyimpan), --db-lewat (tanpa backup)';

    protected $help = <<<'TXT'
Urutan update:
  1. Pemeriksaan awal (koneksi database, folder storage)
  2. Backup database otomatis  -> storage/app/private/<nama-aplikasi>/*.zip
                                  (tampil juga di Pengaturan > Backup/Restore)
  3-5. Perubahan database dalam satu transaksi; bila ada error atau ada data
       yang berkurang, SEMUA dibatalkan (database kembali seperti semula)
  6. Bersihkan cache & buka kembali aplikasi

Contoh:
  php artisan app:update             Update biasa (backup dulu, disarankan)
  php artisan app:update --uji       Coba dulu tanpa menyimpan apa pun
  php artisan app:update --db-lewat  Update tanpa backup (mis. disk penuh)

Instalasi baru (database masih kosong): php artisan app:install
Riwayat update: storage/logs/update.log
TXT;

    /** Tabel yang isinya wajar berkurang karena bukan data sekolah (antrean, cache, sesi, token sementara). */
    private const TABEL_SEMENTARA = [
        'migrations', 'jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks', 'sessions',
        'password_resets', 'password_reset_tokens', 'personal_access_tokens',
    ];

    /** Tabel yang jumlahnya ditampilkan di layar sebagai ringkasan. */
    private const TABEL_RINGKASAN = [
        'users' => 'Pengguna',
        'peserta_didik' => 'Peserta didik',
        'guru' => 'Guru',
        'anggota_rombel' => 'Anggota rombel',
    ];

    private const JUMLAH_LANGKAH = 6;

    /** Langkah yang sedang berjalan, untuk pesan gagal. */
    private string $langkah = 'Pemeriksaan awal';

    /** Hasil backup (null = tidak ada backup). */
    private ?array $backup = null;

    public function handle()
    {
        $mulai = microtime(true);
        $uji = (bool) $this->option('uji');
        $tanpaBackup = (bool) $this->option('db-lewat');

        // ---- 1. Pemeriksaan awal (belum ada yang diubah) ----
        $this->langkah('1', 'Pemeriksaan awal');
        try {
            $info = $this->periksaAwal();
        } catch (Throwable $e) {
            $this->kotakGagal('UPDATE TIDAK DIJALANKAN', [
                'Masalah : ' . $this->ringkas($e->getMessage()),
                'Status  : Database BELUM diubah sama sekali.',
            ]);
            $this->catatRiwayat('DIBATALKAN', null, '?', 'Pemeriksaan awal: ' . $this->ringkas($e->getMessage()));
            return self::FAILURE;
        }
        $this->kotakJudul($info, $uji, $tanpaBackup);

        if (!$uji) {
            $this->aplikasi('down');
        }

        // ---- 2. Backup ----
        $this->langkah('2', 'Backup database');
        if ($uji) {
            $this->line('      Dilewati: mode uji tidak menyimpan perubahan apa pun.');
        } elseif ($tanpaBackup) {
            $this->warn('      DILEWATI atas permintaan (--db-lewat). Update tetap dilindungi rollback, tetapi tidak ada');
            $this->warn('      cadangan bila terjadi masalah di luar database. Sebaiknya backup manual lebih dulu.');
        } elseif (!$this->jalankanBackup($info)) {
            $this->aplikasi('up');
            $this->catatRiwayat('DIBATALKAN', $info['versi_lama'], $info['versi'], 'Backup gagal, database tidak diubah');
            return self::FAILURE;
        }

        // ---- 3-5. Perubahan database dalam satu transaksi ----
        try {
            [$sebelum, $sesudah] = $this->perbaruiDatabase($info['versi'], $info['versi_db'], $uji);
        } catch (Throwable $e) {
            $this->tampilkanGagal($e, $uji);
            $this->catatRiwayat('GAGAL', $info['versi_lama'], $info['versi'], $this->langkah . ': ' . $this->ringkas($e->getMessage())
                . ($this->backup ? ' | backup: ' . basename($this->backup['berkas']) : ''));
            Log::error('app:update gagal, database di-rollback', [
                'langkah' => $this->langkah,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            if (!$uji) {
                $this->aplikasi('up');
            }
            return self::FAILURE;
        }

        if ($uji) {
            $this->catatRiwayat('UJI AMAN', $info['versi_lama'], $info['versi'], count($sebelum) . ' tabel diperiksa');
            $this->kotakSelesai('UJI SELESAI: UPDATE INI AMAN DIJALANKAN', $info, $sebelum, $sesudah, $mulai, [
                'Tidak ada error dan tidak ada data yang berkurang.',
                'Semua perubahan database sudah DIBATALKAN (tidak ada yang tersimpan).',
                'Lanjutkan dengan: php artisan app:update',
            ]);
            return self::SUCCESS;
        }

        // ---- 6. Database sudah tersimpan; langkah berikut tidak menyentuh data (gagal = peringatan saja) ----
        $this->langkah('6', 'Bersihkan cache & buka aplikasi');
        foreach (['cache:clear', 'view:clear', 'config:cache', 'route:cache'] as $perintah) {
            $this->cobaJalankan($perintah);
        }
        $this->perbaikiLinkStorage();
        $this->aplikasi('up');

        $this->catatRiwayat('BERHASIL', $info['versi_lama'], $info['versi'], count($sebelum) . ' tabel diperiksa, tidak ada data berkurang'
            . ($this->backup ? ' | backup: ' . basename($this->backup['berkas']) : ' | tanpa backup'));
        $this->kotakSelesai('UPDATE BERHASIL', $info, $sebelum, $sesudah, $mulai, [
            'Buka e-Rapor di browser lalu tekan Ctrl + F5.',
        ]);
        return self::SUCCESS;
    }

    /** Pemeriksaan sebelum apa pun diubah. Melempar galat berisi langkah perbaikan. */
    private function periksaAwal(): array
    {
        // Folder ini tidak ikut di git (mis. storage/logs), jadi pada hasil clone baru belum ada.
        foreach (['logs', 'framework/cache/data', 'framework/sessions', 'framework/views', 'app/public'] as $folder) {
            @File::ensureDirectoryExists(storage_path($folder), 0775);
        }
        foreach (['app_version.txt', 'db_version.txt'] as $berkas) {
            if (!File::exists(base_path($berkas))) {
                throw new RuntimeException("Berkas {$berkas} tidak ditemukan. Pastikan `git pull` selesai tanpa error.");
            }
        }
        try {
            DB::connection()->getPdo();
            $namaDb = DB::connection()->getDatabaseName();
            $ukuran = (int) DB::selectOne('select pg_database_size(current_database()) as n')->n;
        } catch (Throwable $e) {
            throw new RuntimeException('Tidak bisa terhubung ke database. Periksa DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME,'
                . ' DB_PASSWORD di file .env dan pastikan PostgreSQL berjalan. Detail: ' . $this->ringkas($e->getMessage()));
        }
        // Tabel inti e-Rapor. Perhatikan skema: semester ada di skema `ref`, bukan `public`.
        $tabelInti = ['migrations', 'settings', 'sekolah', 'ref.semester'];
        $tidakAda = array_values(array_filter($tabelInti, fn ($t) => !Schema::hasTable($t)));
        if ($tidakAda) {
            throw new RuntimeException('Database "' . $namaDb . '" belum terpasang (tabel ' . implode(', ', $tidakAda) . ' tidak ada). '
                . 'Bila ini instalasi baru jalankan: php artisan app:install. Bila e-Rapor sudah dipakai, periksa DB_DATABASE di .env.');
        }
        if (!is_writable(storage_path()) || !is_writable(storage_path('logs'))) {
            throw new RuntimeException('Folder storage tidak bisa ditulis (' . storage_path() . '). '
                . (PHP_OS_FAMILY === 'Windows'
                    ? 'Jalankan Command Prompt dengan "Run as administrator".'
                    : 'Jalankan sebagai pemilik folder (mis. sudo -u www-data php artisan app:update) atau perbaiki izin folder storage.'));
        }

        return [
            'versi' => trim(File::get(base_path('app_version.txt'))),
            'versi_db' => trim(File::get(base_path('db_version.txt'))),
            'versi_lama' => Setting::where('key', 'app_version')->value('value'),
            'database' => $namaDb,
            'ukuran' => $ukuran,
            'sistem' => PHP_OS_FAMILY . ' | PHP ' . PHP_VERSION,
        ];
    }

    /** Backup database. false = gagal (pesan sudah ditampilkan, database belum diubah). */
    private function jalankanBackup(array $info): bool
    {
        $layanan = app(BackupDatabase::class);
        $folder = $layanan->folder();
        $bebas = @disk_free_space(is_dir($folder) ? $folder : storage_path());
        $this->line('      Membackup database ' . $info['database'] . ' (' . $this->ukuran($info['ukuran']) . '). Bisa beberapa menit,');
        $this->line('      JANGAN tutup jendela ini ...');
        if ($bebas !== false && $bebas < $info['ukuran']) {
            $this->warn('      Peringatan: sisa ruang disk ' . $this->ukuran((int) $bebas) . ', mungkin tidak cukup untuk backup.');
        }
        try {
            $this->backup = $layanan->jalankan();
        } catch (Throwable $e) {
            Log::error('app:update: backup gagal, update dihentikan', ['error' => $e->getMessage()]);
            $alasan = array_values(array_filter(array_map('trim', explode("\n", $e->getMessage()))));
            $baris = ['Masalah : Backup database tidak berhasil dibuat.'];
            foreach (array_slice($alasan, 0, 5) as $a) {
                $baris[] = '          - ' . $this->ringkas($a);
            }
            $baris[] = 'Status  : Update DIHENTIKAN. Database BELUM diubah sama sekali, data Anda aman.';
            $baris[] = '';
            $baris[] = 'Pilihan:';
            $baris[] = '  1. Perbaiki penyebabnya (mis. kosongkan ruang disk), lalu ulangi: php artisan app:update';
            $baris[] = '  2. Backup manual dari menu Pengaturan > Backup/Restore, lalu update tanpa backup otomatis:';
            $baris[] = '     php artisan app:update --db-lewat';
            $this->kotakGagal('BACKUP GAGAL', $baris);
            return false;
        }
        foreach ($this->backup['catatan'] as $catatan) {
            $this->line('      <comment>' . $this->ringkas($catatan) . '</comment>');
        }
        $this->line('      <info>OK</info> Backup selesai (' . $this->ukuran($this->backup['ukuran']) . ', lewat ' . $this->backup['jalur'] . ')');
        $this->line('         ' . $this->backup['berkas']);
        return true;
    }

    /**
     * Seluruh perubahan database dalam satu transaksi. Mengembalikan [jumlah sebelum, jumlah sesudah] per tabel.
     * Melempar galat (setelah rollback) bila ada langkah gagal atau ada data berkurang.
     */
    private function perbaruiDatabase(string $versi, string $versiDb, bool $uji): array
    {
        DB::beginTransaction();
        try {
            $this->langkah('3', 'Menghitung data');
            $sebelum = $this->hitungData();
            $this->line('      ' . count($sebelum) . ' tabel | ' . $this->ringkasJumlah($sebelum));

            $this->langkah('4', 'Semester, peran & struktur database');
            $this->langkah = 'Semester & tahun ajaran';
            $this->jalankan('app:update-smt');

            $this->langkah = 'Peran & hak akses';
            $this->perbaruiPeran();

            $this->langkah = 'Migrasi (struktur) database';
            // Seperti versi resmi: tanpa --force. Di APP_ENV=production migrate bertanya "Are you sure?"; dijawab No
            // → kode keluar bukan 0 → seluruh update dibatalkan (rollback), tidak lagi terlewat diam-diam.
            // --paksa: dipanggil restore lewat web (sudah dikonfirmasi admin, tidak ada terminal untuk menjawab).
            $this->jalankan('migrate', $this->option('paksa') ? ['--force' => true] : []);

            $this->langkah('5', 'Data referensi, versi & cek data');
            $this->langkah = 'Data referensi & versi';
            $this->perbaruiReferensi($versi, $versiDb);

            $this->langkah = 'Cek data';
            $sesudah = $this->hitungData();
            $berkurang = $this->dataBerkurang($sebelum, $sesudah);
            if ($berkurang) {
                throw new RuntimeException("Ada data yang berkurang:\n" . implode("\n", $berkurang));
            }
            $this->line('      <info>OK</info> Tidak ada data yang berkurang (' . count($sesudah) . ' tabel diperiksa)');

            if (DB::transactionLevel() !== 1) {
                throw new RuntimeException('Transaksi database tidak seimbang (level ' . DB::transactionLevel() . '), update dibatalkan demi keamanan.');
            }
        } catch (Throwable $e) {
            $this->batalkan();
            throw $e;
        }

        if ($uji) {
            $this->batalkan();
        } else {
            DB::commit();
        }
        return [$sebelum, $sesudah];
    }

    /** Rollback seluruh transaksi (semua level), apa pun yang terjadi di dalamnya. */
    private function batalkan(): void
    {
        try {
            DB::rollBack(0);
        } catch (Throwable $e) {
            // Koneksi putus: PostgreSQL sendiri membatalkan transaksi yang belum di-commit.
            Log::warning('app:update: rollback gagal dijalankan, transaksi dibatalkan oleh PostgreSQL', ['error' => $e->getMessage()]);
        }
    }

    private function perbaruiPeran(): void
    {
        $all_semester = Semester::whereHas('tahun_ajaran', function ($query) {
            $query->where('periode_aktif', 1);
        })->get();
        $adminRole = Role::where('name', 'admin')->first();
        $users = User::whereNotNull('sekolah_id')->whereNull('guru_id')->whereNull('peserta_didik_id')->get();
        foreach ($all_semester as $semester) {
            $team = Team::updateOrCreate([
                'name' => $semester->nama,
                'display_name' => $semester->nama,
                'description' => $semester->nama,
            ]);
            foreach ($users as $user) {
                if (!$user->hasRole($adminRole, $team)) {
                    $user->addRole($adminRole, $team);
                }
            }
        }
        // Semester aktif TIDAK lagi ditulis mati ke 20251 di sini (dulu menimpa hasil app:update-smt sehingga
        // sekolah kembali ke 2025/2026 dan data tahun berjalan tampak hilang). Semester aktif diatur app:update-smt.
        $newRoles = [
            [
                'name' => 'pembimbing',
                'display_name' => 'Pembimbing PKL',
                'description' => 'Guru Pembimbing PKL',
            ],
            [
                'name' => 'tu',
                'display_name' => 'Tata Usaha',
                'description' => 'Tata Usaha',
            ],
            [
                'name' => 'pilihan',
                'display_name' => 'Wali Kelas Matpel Pilihan',
                'description' => 'Wali Kelas Matpel Pilihan',
            ],
        ];
        foreach ($newRoles as $roleData) {
            Role::updateOrCreate(
                ['name' => $roleData['name']],
                [
                    'display_name' => $roleData['display_name'],
                    'description' => $roleData['description'],
                ],
            );
        }
        foreach (Role::get() as $role) {
            $permissions = Permission::updateOrCreate(
                ['name' => $role->name],
                [
                    'display_name' => $role->display_name,
                    'description' => $role->description,
                ]
            )->id;
            $role->permissions()->sync($permissions);
        }
    }

    private function perbaruiReferensi(string $versi, string $versiDb): void
    {
        Kelompok::updateOrCreate(
            ['kelompok_id' => 18],
            [
                'nama_kelompok' => 'Mata Pelajaran Pilihan',
                'kurikulum' => 2022,
                'kkm' => NULL,
                'last_sync' => now(),
            ]
        );
        // Referensi pekerjaan baru (v8.0.5 resmi: ASN, Perdagangan). PekerjaanSeeder kini tanpa truncate (updateOrInsert);
        // --force supaya di APP_ENV=production tidak bertanya "Are you sure?" (bawaan No = seeder terlewat diam-diam).
        $this->jalankan('db:seed', ['--class' => 'PekerjaanSeeder', '--force' => true]);
        Setting::updateOrCreate(['key' => 'app_version'], ['value' => $versi]);
        Setting::updateOrCreate(['key' => 'db_version'], ['value' => $versiDb]);
    }

    /** Jumlah baris setiap tabel di semua skema (public, ref, dapodik, ...), kecuali TABEL_SEMENTARA. */
    private function hitungData(): array
    {
        $tabel = DB::select("
            select table_schema as skema, table_name as nama
            from information_schema.tables
            where table_type = 'BASE TABLE'
              and table_schema not in ('pg_catalog', 'information_schema')
              and table_schema not like 'pg\\_%'
            order by 1, 2");
        $jumlah = [];
        foreach ($tabel as $t) {
            if ($t->skema === 'public' && in_array($t->nama, self::TABEL_SEMENTARA, true)) {
                continue;
            }
            $label = $t->skema === 'public' ? $t->nama : $t->skema . '.' . $t->nama;
            $jumlah[$label] = (int) DB::selectOne('select count(*) as n from ' . $this->kutip($t->skema) . '.' . $this->kutip($t->nama))->n;
        }
        return $jumlah;
    }

    /** Daftar tabel yang berkurang atau hilang (kosong = aman). */
    private function dataBerkurang(array $sebelum, array $sesudah): array
    {
        $masalah = [];
        foreach ($sebelum as $tabel => $n) {
            if ($n === 0) {
                continue;
            }
            if (!array_key_exists($tabel, $sesudah)) {
                $masalah[] = "Tabel {$tabel} hilang (sebelumnya " . $this->angka($n) . ' baris)';
            } elseif ($sesudah[$tabel] < $n) {
                $masalah[] = "Tabel {$tabel} berkurang dari " . $this->angka($n) . ' menjadi ' . $this->angka($sesudah[$tabel]);
            }
        }
        return $masalah;
    }

    /** Jalankan perintah artisan; kode keluar selain 0 = galat (memicu rollback). */
    private function jalankan(string $perintah, array $opsi = []): void
    {
        $kode = $this->call($perintah, $opsi);
        if ($kode !== self::SUCCESS) {
            throw new RuntimeException("Perintah `{$perintah}` berakhir dengan kode {$kode}.");
        }
    }

    /** Untuk langkah sesudah database tersimpan: gagal = peringatan saja. */
    private function cobaJalankan(string $perintah, array $opsi = []): void
    {
        try {
            if ($this->callSilently($perintah, $opsi) !== self::SUCCESS) {
                $this->warn("      Peringatan: `{$perintah}` tidak berhasil. Database tetap aman; coba jalankan ulang: php artisan {$perintah}");
            }
        } catch (Throwable $e) {
            $this->warn("      Peringatan: `{$perintah}` gagal: " . $this->ringkas($e->getMessage()));
        }
    }

    /** Mode pemeliharaan: 'down' saat update, 'up' sesudahnya. Gagal tidak menghentikan update. */
    private function aplikasi(string $mode): void
    {
        $this->cobaJalankan($mode, $mode === 'down' ? ['--retry' => 60] : []);
    }

    /**
     * Pastikan public/storage menjadi link ke storage/app/public (foto siswa, TTD, logo) TANPA PERNAH menghapus isi
     * folder. Dulu folder ini dihapus dengan `rmdir /s /q` / `rm -rf`: bila public/storage berupa folder biasa berisi
     * berkas (bukan link), foto & TTD ikut terhapus dan tidak bisa di-rollback karena di luar database.
     */
    private function perbaikiLinkStorage(): void
    {
        $link = public_path('storage');
        $target = realpath(storage_path('app/public'));
        $tujuan = realpath($link);
        if ($target !== false && $tujuan === $target) {
            return; // link sudah benar
        }
        $folderBiasa = is_dir($link) && !is_link($link) && $tujuan === realpath(public_path()) . DIRECTORY_SEPARATOR . 'storage';
        if ($folderBiasa && count(scandir($link)) > 2) {
            $this->warn('      Peringatan: public/storage adalah folder biasa berisi berkas (bukan link), jadi TIDAK diubah.');
            $this->warn('      Pindahkan isinya ke storage/app/public, hapus folder public/storage, lalu jalankan `php artisan storage:link`.');
            return;
        }
        // Link lama/rusak atau folder kosong. unlink/rmdir tidak pernah menghapus isi folder tujuan link.
        if (file_exists($link) || is_link($link)) {
            @unlink($link) || @rmdir($link);
        }
        if (file_exists($link) || is_link($link)) {
            $this->warn('      Peringatan: public/storage tidak bisa diperbarui. Hapus manual lalu jalankan `php artisan storage:link`.');
            return;
        }
        $this->cobaJalankan('storage:link');
    }

    // ------------------------------------------------------------------ tampilan

    private function langkah(string $nomor, string $judul): void
    {
        $this->langkah = $judul;
        $this->newLine();
        $this->line('<info>[' . $nomor . '/' . self::JUMLAH_LANGKAH . ']</info> <options=bold>' . $judul . '</>');
    }

    private function garis(string $warna, string $huruf = '='): void
    {
        $this->line('<fg=' . $warna . '>' . str_repeat($huruf, 66) . '</>');
    }

    private function kotakJudul(array $info, bool $uji, bool $tanpaBackup): void
    {
        $mode = $uji ? 'UJI (semua perubahan dibatalkan di akhir)'
            : ($tanpaBackup ? 'Update TANPA backup (--db-lewat)' : 'Update biasa (backup otomatis)');
        $this->line('      <info>OK</info> Database terhubung, e-Rapor terpasang, folder storage bisa ditulis');
        $this->newLine();
        $this->garis('cyan');
        $this->line('<fg=cyan;options=bold> UPDATE e-RAPOR SMK</>');
        $this->garis('cyan');
        $this->line(' Versi     : ' . ($info['versi_lama'] ?: '?') . '  ->  ' . $info['versi']);
        $this->line(' Database  : ' . $info['database'] . ' (' . $this->ukuran($info['ukuran']) . ')');
        $this->line(' Sistem    : ' . $info['sistem']);
        $this->line(' Mode      : ' . $mode);
        $this->garis('cyan');
    }

    private function kotakSelesai(string $judul, array $info, array $sebelum, array $sesudah, float $mulai, array $pesan): void
    {
        $this->newLine();
        $this->garis('green');
        $this->line('<fg=green;options=bold> ' . $judul . '</>');
        $this->garis('green');
        $this->line(' Versi     : ' . ($info['versi_lama'] ?: '?') . '  ->  ' . $info['versi']);
        if ($this->backup) {
            $this->line(' Backup    : ' . $this->backup['berkas']);
            $this->line('             (' . $this->ukuran($this->backup['ukuran']) . '; bisa diunduh/di-restore di Pengaturan > Backup/Restore)');
        } elseif (!$this->option('uji')) {
            $this->line(' Backup    : tidak dibuat (--db-lewat)');
        }
        $this->line(' Data      : (sebelum -> sesudah)');
        foreach (self::TABEL_RINGKASAN as $tabel => $nama) {
            if (array_key_exists($tabel, $sebelum)) {
                $this->line(sprintf('   %-16s %10s  ->  %s', $nama, $this->angka($sebelum[$tabel]), $this->angka($sesudah[$tabel] ?? 0)));
            }
        }
        if (!$this->option('uji')) {
            try {
                if ($semester = Semester::where('periode_aktif', 1)->value('nama')) {
                    $this->line(' Semester  : ' . $semester . ' (aktif)');
                }
            } catch (Throwable $e) {
                // hanya informasi
            }
        }
        $this->line(' Waktu     : ' . $this->durasi(microtime(true) - $mulai));
        $this->line(' Riwayat   : storage/logs/update.log');
        $this->garis('green', '-');
        foreach ($pesan as $p) {
            $this->line(' ' . $p);
        }
        $this->garis('green');
    }

    private function kotakGagal(string $judul, array $baris): void
    {
        $this->newLine();
        $this->garis('red');
        $this->line('<fg=white;bg=red;options=bold> ' . $judul . ' </>');
        $this->garis('red');
        foreach ($baris as $b) {
            $this->line(' ' . $b);
        }
        $this->garis('red');
    }

    private function tampilkanGagal(Throwable $e, bool $uji): void
    {
        $pesan = array_values(array_filter(array_map('trim', explode("\n", $e->getMessage()))));
        $baris = [
            'Langkah : ' . $this->langkah,
            'Masalah : ' . $this->ringkas($pesan[0] ?? get_class($e)),
        ];
        foreach (array_slice($pesan, 1, 10) as $b) {
            $baris[] = '          - ' . $this->ringkas($b);
        }
        if (count($pesan) > 11) {
            $baris[] = '          ... dan ' . (count($pesan) - 11) . ' lainnya (lihat storage/logs/laravel.log)';
        }
        if ($uji) {
            $baris[] = 'Status  : MODE UJI, tidak ada perubahan yang disimpan. Update ini BELUM AMAN dijalankan.';
        } else {
            $baris[] = 'Status  : SEMUA perubahan database DIBATALKAN. Data Anda aman, sama seperti sebelum update.';
            if ($this->backup) {
                $baris[] = 'Backup  : ' . $this->backup['berkas'] . ' (cadangan tambahan, tidak perlu di-restore)';
            }
        }
        $baris[] = 'Detail  : storage/logs/laravel.log dan storage/logs/update.log';
        $baris[] = '';
        $baris[] = 'Yang perlu dilakukan:';
        $baris[] = '  - Foto/salin pesan ini dan laporkan ke pengembang. Jangan ulangi update sebelum ada perbaikan.';
        if (!$uji) {
            $baris[] = '  - e-Rapor tetap bisa dipakai. Bila ada halaman yang error (kode sudah versi baru, database masih';
            $baris[] = '    versi lama), kembalikan kode ke versi sebelum `git pull` dengan: git reset --hard ORIG_HEAD';
        }
        $this->kotakGagal($uji ? 'UJI GAGAL' : 'UPDATE GAGAL', $baris);
    }

    private function catatRiwayat(string $status, ?string $dari, string $ke, string $keterangan): void
    {
        try {
            File::append(
                storage_path('logs/update.log'),
                sprintf("[%s] %s | %s -> %s | %s\n", now()->format('Y-m-d H:i:s'), $status, $dari ?: '?', $ke, $keterangan)
            );
        } catch (Throwable $e) {
            // riwayat hanya pelengkap
        }
    }

    private function ringkasJumlah(array $jumlah): string
    {
        $teks = [];
        foreach (self::TABEL_RINGKASAN as $tabel => $nama) {
            if (array_key_exists($tabel, $jumlah)) {
                $teks[] = strtolower($nama) . ' ' . $this->angka($jumlah[$tabel]);
            }
        }
        return implode(' | ', $teks);
    }

    private function kutip(string $nama): string
    {
        return '"' . str_replace('"', '""', $nama) . '"';
    }

    private function angka(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }

    private function ukuran(int $byte): string
    {
        return $byte >= 1073741824
            ? number_format($byte / 1073741824, 1, ',', '.') . ' GB'
            : number_format($byte / 1048576, 1, ',', '.') . ' MB';
    }

    private function durasi(float $detik): string
    {
        $detik = (int) round($detik);
        return $detik >= 60 ? intdiv($detik, 60) . ' menit ' . ($detik % 60) . ' detik' : $detik . ' detik';
    }

    private function ringkas(string $teks): string
    {
        $teks = trim(preg_replace('/\s+/', ' ', $teks));
        return mb_strlen($teks) > 300 ? mb_substr($teks, 0, 300) . '…' : $teks;
    }
}
