<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Pemasangan e-Rapor SMK pertama kali (database masih kosong), Windows maupun Linux, cukup satu perintah:
 *   php artisan app:install
 *
 * Aman dijalankan ulang bila instalasi sebelumnya terputus. DITOLAK bila database sudah berisi data sekolah,
 * supaya tidak pernah menimpa/mengosongkan e-Rapor yang sedang dipakai (untuk itu gunakan app:update).
 */
class Install extends Command
{
    protected $signature = 'app:install';

    protected $description = 'Pasang e-Rapor pertama kali (database kosong): buat database, tabel, data awal. Untuk e-Rapor yang sudah dipakai gunakan app:update';

    protected $help = <<<'TXT'
Langkah sebelum menjalankan:
  1. Salin .env.example menjadi .env
  2. Isi koneksi database di .env (DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD)
  3. composer install

Yang dikerjakan app:install:
  - membuat APP_KEY bila belum ada
  - membuat database bila belum ada
  - membuat tabel & mengisi data awal (referensi, semester, peran)
  - mengatur semester aktif sesuai tanggal, link storage, cache

Perintah ini DITOLAK bila database sudah berisi data sekolah.
TXT;

    public function handle()
    {
        $this->newLine();
        $this->line('<fg=cyan>' . str_repeat('=', 66) . '</>');
        $this->line('<fg=cyan;options=bold> PEMASANGAN e-RAPOR SMK (instalasi baru)</>');
        $this->line('<fg=cyan>' . str_repeat('=', 66) . '</>');

        try {
            $this->langkah('1/5', 'Kunci aplikasi (APP_KEY)');
            if (!file_exists(base_path('.env'))) {
                throw new RuntimeException('File .env belum ada. Salin .env.example menjadi .env, isi koneksi database, lalu ulangi.');
            }
            foreach (['logs', 'framework/cache/data', 'framework/sessions', 'framework/views', 'app/public'] as $folder) {
                File::ensureDirectoryExists(storage_path($folder), 0775);
            }
            if (!config('app.key')) {
                $this->jalankan('key:generate', ['--force' => true]);
            } else {
                $this->line('      Sudah ada.');
            }

            $this->langkah('2/5', 'Database');
            $this->siapkanDatabase();

            $this->langkah('3/5', 'Struktur tabel');
            $this->jalankan('migrate', ['--force' => true]);

            $this->langkah('4/5', 'Data awal (referensi, semester, peran) - bisa beberapa menit');
            $this->jalankan('db:seed', ['--force' => true]);

            $this->langkah('5/5', 'Penyelesaian (semester aktif, peran, versi, cache)');
            // Database masih kosong (belum ada data sekolah), tidak ada yang perlu dibackup.
            $this->jalankan('app:update', ['--db-lewat' => true]);
        } catch (Throwable $e) {
            $this->newLine();
            $this->line('<fg=red>' . str_repeat('=', 66) . '</>');
            $this->line('<fg=white;bg=red;options=bold> PEMASANGAN GAGAL </>');
            $this->line('<fg=red>' . str_repeat('=', 66) . '</>');
            foreach (array_filter(array_map('trim', explode("\n", $e->getMessage()))) as $baris) {
                $this->line(' ' . $baris);
            }
            $this->line(' Perbaiki penyebabnya lalu jalankan ulang: php artisan app:install');
            $this->line('<fg=red>' . str_repeat('=', 66) . '</>');
            return self::FAILURE;
        }

        $url = rtrim((string) config('app.url'), '/') ?: 'http://localhost:8154';
        $this->newLine();
        $this->line('<fg=green>' . str_repeat('=', 66) . '</>');
        $this->line('<fg=green;options=bold> PEMASANGAN SELESAI</>');
        $this->line('<fg=green>' . str_repeat('=', 66) . '</>');
        $this->line(' Langkah berikutnya: daftarkan sekolah (pilih salah satu)');
        $this->line('  a. Dari aplikasi sinkron Dapodik (erapor-sync): isi URL ' . $url);
        $this->line('     lalu klik "Registrasi ke e-Rapor" (tanpa internet).');
        $this->line('  b. Lewat internet: php artisan app:register  (NPSN, email & password Dapodik)');
        if (config('app.registration')) {
            $this->line('     atau buka ' . $url . ' lalu klik Daftar.');
        }
        $this->line(' Login memakai email & password admin/operator Dapodik.');
        $this->line(' Update berikutnya cukup: git pull lalu php artisan app:update');
        $this->line('<fg=green>' . str_repeat('=', 66) . '</>');
        return self::SUCCESS;
    }

    /** Pastikan database bisa dihubungi (dibuat bila belum ada) dan BELUM berisi data sekolah. */
    private function siapkanDatabase(): void
    {
        $koneksi = config('database.default');
        $nama = config("database.connections.{$koneksi}.database");
        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            if (!str_contains($e->getMessage(), 'does not exist') && !str_contains($e->getMessage(), 'tidak ada')) {
                throw new RuntimeException("Tidak bisa terhubung ke database \"{$nama}\". Periksa DB_HOST, DB_PORT, DB_USERNAME,"
                    . " DB_PASSWORD di .env dan pastikan PostgreSQL berjalan.\nDetail: " . $e->getMessage());
            }
            $this->buatDatabase($koneksi, $nama);
        }
        $this->line('      Terhubung ke database "' . $nama . '".');

        if (Schema::hasTable('sekolah') && DB::table('sekolah')->exists()) {
            throw new RuntimeException("Database \"{$nama}\" sudah berisi data sekolah, jadi pemasangan DIBATALKAN (tidak ada yang diubah).\n"
                . 'Untuk e-Rapor yang sudah dipakai gunakan: php artisan app:update');
        }
        if (Schema::hasTable('migrations')) {
            $this->line('      Tabel sudah ada sebagian (instalasi sebelumnya terputus), dilanjutkan.');
        }
    }

    /** Buat database lewat database bawaan "postgres" dengan akun dari .env. */
    private function buatDatabase(string $koneksi, string $nama): void
    {
        if (!preg_match('/^[A-Za-z0-9_\-]+$/', $nama)) {
            throw new RuntimeException("Nama database \"{$nama}\" tidak valid. Gunakan huruf, angka, _ atau -.");
        }
        $this->line("      Database \"{$nama}\" belum ada, dibuat sekarang ...");
        Config::set('database.connections.pemasangan', array_merge(
            config("database.connections.{$koneksi}"),
            ['database' => 'postgres']
        ));
        try {
            DB::connection('pemasangan')->statement('create database "' . $nama . '" encoding \'UTF8\'');
        } catch (Throwable $e) {
            throw new RuntimeException("Database \"{$nama}\" belum ada dan tidak bisa dibuat otomatis (akun database tidak punya izin"
                . " membuat database?). Buat manual, lalu ulangi.\nDetail: " . $e->getMessage());
        } finally {
            DB::purge('pemasangan');
        }
        DB::purge($koneksi);
        DB::connection()->getPdo();
    }

    private function langkah(string $nomor, string $judul): void
    {
        $this->newLine();
        $this->line('<info>[' . $nomor . ']</info> <options=bold>' . $judul . '</>');
    }

    private function jalankan(string $perintah, array $opsi = []): void
    {
        $kode = $this->call($perintah, $opsi);
        if ($kode !== self::SUCCESS) {
            throw new RuntimeException("Langkah `php artisan {$perintah}` gagal (kode {$kode}). Lihat pesan di atas.");
        }
    }
}
