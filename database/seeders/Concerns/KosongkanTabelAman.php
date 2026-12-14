<?php

namespace Database\Seeders\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Pengganti `DB::table(...)->truncate()` di seeder.
 *
 * Di PostgreSQL, Laravel menjalankan truncate sebagai `TRUNCATE ... RESTART IDENTITY CASCADE`: SEMUA tabel yang
 * ber-foreign key ke tabel itu ikut dikosongkan, berantai. Contoh v8.0.5 resmi: mengosongkan ref.pekerjaan ikut
 * mengosongkan peserta_didik → users & anggota_rombel → tabel nilai.
 *
 * Seeder pengosong hanya untuk instalasi baru. Bila database sudah berisi data sekolah, seeder dihentikan dengan
 * galat (di dalam `php artisan app:update` galat ini membatalkan seluruh update, data tetap utuh).
 */
trait KosongkanTabelAman
{
    /** Hentikan seeder bila database sudah berisi data sekolah (seeder hanya untuk instalasi baru). */
    protected function pastikanInstalasiBaru(): void
    {
        if (Schema::hasTable('sekolah') && DB::table('sekolah')->exists()) {
            throw new RuntimeException(
                'Database sudah berisi data sekolah, `php artisan db:seed` DIBATALKAN supaya data tidak terhapus. '
                . 'db:seed hanya untuk instalasi baru (php artisan app:install). Untuk update gunakan: php artisan app:update'
            );
        }
    }

    protected function kosongkanTabel(string $tabel): void
    {
        if (Schema::hasTable('sekolah') && DB::table('sekolah')->exists()) {
            throw new RuntimeException(
                static::class . " dibatalkan: mengosongkan tabel {$tabel} akan ikut menghapus data sekolah "
                . '(siswa, guru, pengguna, nilai). Seeder pengosong hanya untuk instalasi baru.'
            );
        }
        DB::table($tabel)->truncate();
    }
}
