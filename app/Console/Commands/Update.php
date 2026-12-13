<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Setting;
use App\Models\Semester;
use App\Models\Role;
use App\Models\User;
use App\Models\Team;
use App\Models\Permission;
use App\Models\Kelompok;
use RuntimeException;
use Throwable;
use File;

/**
 * Memperbaharui e-Rapor SMK setelah `git pull`, dengan pengaman data:
 *
 * 1. Semua perubahan database (semester, peran, migrasi, data referensi) berjalan dalam SATU transaksi PostgreSQL.
 *    Gagal di langkah mana pun → semua perubahan dibatalkan (rollback): database kembali seperti sebelum update.
 * 2. Jumlah baris setiap tabel dihitung sebelum & sesudah. Update tidak pernah mengurangi data, jadi bila ada tabel
 *    yang berkurang, update dianggap gagal dan di-rollback. Contoh nyata: v8.0.5 resmi menjalankan PekerjaanSeeder
 *    yang berisi TRUNCATE ... CASCADE → peserta_didik, users, anggota_rombel & nilai ikut kosong TANPA error.
 * 3. Selama update aplikasi dalam mode pemeliharaan (tidak ada input nilai di tengah proses).
 * 4. --uji: jalankan seluruh update lalu SELALU rollback, untuk mencoba update baru tanpa risiko.
 *
 * Riwayat setiap update dicatat di storage/logs/update.log.
 */
class Update extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:update {--uji : Coba seluruh update lalu batalkan semua perubahan database (tanpa risiko)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Memperbaharui aplikasi e-Rapor SMK dengan aman (transaksi + rollback otomatis)';

    /** Tabel yang isinya wajar berkurang karena bukan data sekolah (antrean, cache, sesi, token sementara). */
    private const TABEL_SEMENTARA = [
        'migrations', 'jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks', 'sessions',
        'password_resets', 'password_reset_tokens', 'personal_access_tokens',
    ];

    /** Tabel yang jumlahnya ditampilkan di layar sebagai ringkasan. */
    private const TABEL_RINGKASAN = ['users', 'peserta_didik', 'guru', 'anggota_rombel'];

    /** Langkah yang sedang berjalan, untuk pesan gagal. */
    private string $langkah = 'Persiapan';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $uji = (bool) $this->option('uji');
        $versi = trim(File::get(base_path('app_version.txt')));
        $versiDb = trim(File::get(base_path('db_version.txt')));
        $versiLama = $this->versiTerpasang();

        if ($uji) {
            $this->warn('MODE UJI: seluruh update dijalankan lalu SEMUA perubahan database DIBATALKAN. Tidak ada yang tersimpan.');
        } else {
            $this->aplikasi('down');
        }

        try {
            $jumlahTabel = $this->perbaruiDatabase($versi, $versiDb, $uji);
        } catch (Throwable $e) {
            $this->tampilkanGagal($e, $uji);
            $this->catatRiwayat('GAGAL', $versiLama, $versi, $this->langkah . ': ' . $this->ringkas($e->getMessage()));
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
            $this->catatRiwayat('UJI AMAN', $versiLama, $versi, $jumlahTabel . ' tabel diperiksa');
            $this->newLine();
            $this->info('UJI SELESAI: update ini AMAN dijalankan (tidak ada error, tidak ada data berkurang).');
            $this->info('Semua perubahan database sudah dibatalkan. Jalankan `php artisan app:update` untuk update sungguhan.');
            return self::SUCCESS;
        }

        // Database sudah tersimpan. Langkah berikut tidak menyentuh data; bila gagal cukup diberi peringatan.
        foreach (['cache:clear', 'view:clear', 'config:cache', 'route:cache'] as $perintah) {
            $this->cobaJalankan($perintah);
        }
        $this->perbaikiLinkStorage();
        $this->aplikasi('up');

        $this->catatRiwayat('BERHASIL', $versiLama, $versi, $jumlahTabel . ' tabel diperiksa, tidak ada data berkurang');
        $this->info('Berhasil memperbaharui aplikasi e-Rapor SMK ke versi ' . $versi);
        return self::SUCCESS;
    }

    /**
     * Seluruh perubahan database dalam satu transaksi. Mengembalikan jumlah tabel yang diperiksa.
     * Melempar galat (setelah rollback) bila ada langkah gagal atau ada data berkurang.
     */
    private function perbaruiDatabase(string $versi, string $versiDb, bool $uji): int
    {
        DB::beginTransaction();
        try {
            $this->langkah = 'Menghitung data';
            $sebelum = $this->hitungData();
            $this->line('<info>[1/4]</info> Menghitung data ...... ' . count($sebelum) . ' tabel | ' . $this->ringkasJumlah($sebelum));

            $this->langkah = 'Semester & tahun ajaran';
            $this->line('<info>[2/4]</info> Semester, peran & migrasi');
            $this->jalankan('app:update-smt');

            $this->langkah = 'Peran & hak akses';
            $this->perbaruiPeran();

            $this->langkah = 'Migrasi database';
            // Seperti versi resmi: tanpa --force. Di APP_ENV=production migrate bertanya "Are you sure?"; dijawab No
            // → kode keluar bukan 0 → seluruh update dibatalkan (rollback), tidak lagi terlewat diam-diam.
            $this->jalankan('migrate');

            $this->langkah = 'Data referensi & versi';
            $this->line('<info>[3/4]</info> Data referensi & versi');
            $this->perbaruiReferensi($versi, $versiDb);

            $this->langkah = 'Cek data';
            $sesudah = $this->hitungData();
            $berkurang = $this->dataBerkurang($sebelum, $sesudah);
            if ($berkurang) {
                throw new RuntimeException("Ada data yang berkurang:\n" . implode("\n", $berkurang));
            }
            $this->line('<info>[4/4]</info> Cek data ............. ' . $this->ringkasJumlah($sesudah) . ' | tidak ada data berkurang ✓');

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
        return count($sebelum);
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
            if ($this->call($perintah, $opsi) !== self::SUCCESS) {
                $this->warn("Peringatan: `{$perintah}` tidak berhasil. Database tetap aman; coba jalankan ulang perintah itu.");
            }
        } catch (Throwable $e) {
            $this->warn("Peringatan: `{$perintah}` gagal: " . $this->ringkas($e->getMessage()));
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
            $this->warn('Peringatan: public/storage adalah folder biasa berisi berkas (bukan link), jadi TIDAK diubah.');
            $this->warn('Pindahkan isinya ke storage/app/public, hapus folder public/storage, lalu jalankan `php artisan storage:link`.');
            return;
        }
        // Link lama/rusak atau folder kosong. unlink/rmdir tidak pernah menghapus isi folder tujuan link.
        if (file_exists($link) || is_link($link)) {
            @unlink($link) || @rmdir($link);
        }
        if (file_exists($link) || is_link($link)) {
            $this->warn('Peringatan: public/storage tidak bisa diperbarui. Hapus manual lalu jalankan `php artisan storage:link`.');
            return;
        }
        $this->cobaJalankan('storage:link');
    }

    private function tampilkanGagal(Throwable $e, bool $uji): void
    {
        $baris = array_values(array_filter(array_map('trim', explode("\n", $e->getMessage()))));
        $this->newLine();
        $this->error(' UPDATE GAGAL ');
        $this->line('  Langkah : ' . $this->langkah);
        $this->line('  Masalah : ' . $this->ringkas($baris[0] ?? get_class($e)));
        foreach (array_slice($baris, 1, 10) as $b) {
            $this->line('            - ' . $this->ringkas($b));
        }
        if (count($baris) > 11) {
            $this->line('            ... dan ' . (count($baris) - 11) . ' lainnya (lihat storage/logs/laravel.log)');
        }
        if ($uji) {
            $this->line('  Status  : MODE UJI, tidak ada perubahan yang disimpan. Update ini TIDAK AMAN dijalankan.');
        } else {
            $this->line('  Status  : SEMUA perubahan database DIBATALKAN. Data Anda aman, sama seperti sebelum update.');
        }
        $this->line('  Detail  : storage/logs/laravel.log dan storage/logs/update.log');
        $this->newLine();
        $this->line('  Yang perlu dilakukan:');
        $this->line('  - Salin pesan ini dan laporkan ke pengembang. Jangan ulangi update sebelum ada perbaikan.');
        if (!$uji) {
            $this->line('  - Catatan teknisi: kode program sudah versi baru, database masih versi lama. Bila ada halaman');
            $this->line('    yang error, kembalikan kode ke versi sebelum `git pull` dengan: git reset --hard ORIG_HEAD');
        }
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

    private function versiTerpasang(): ?string
    {
        try {
            return Setting::where('key', 'app_version')->value('value');
        } catch (Throwable $e) {
            return null;
        }
    }

    private function ringkasJumlah(array $jumlah): string
    {
        $teks = [];
        foreach (self::TABEL_RINGKASAN as $tabel) {
            if (array_key_exists($tabel, $jumlah)) {
                $teks[] = $tabel . ' ' . $this->angka($jumlah[$tabel]);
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

    private function ringkas(string $teks): string
    {
        $teks = trim(preg_replace('/\s+/', ' ', $teks));
        return mb_strlen($teks) > 300 ? mb_substr($teks, 0, 300) . '…' : $teks;
    }
}
