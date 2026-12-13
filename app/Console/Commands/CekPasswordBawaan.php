<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PasswordBawaan;
use Illuminate\Console\Command;

/**
 * Isi cache "masih password bawaan?" untuk akun yang belum pernah dicek, supaya Unduh Pengguna & daftar Akses
 * Pengguna langsung cepat (bcrypt ±250 ms per akun hanya dibayar sekali di sini). Aman diulang: akun yang sudah
 * tercatat dilewati. Akun yang password-nya diatur/diganti lewat aplikasi otomatis tercatat (PasswordBawaan::ingat).
 */
class CekPasswordBawaan extends Command
{
    protected $signature = 'pengguna:cek-password-bawaan {--sekolah= : Batasi ke satu sekolah_id}';

    protected $description = 'Isi cache status password bawaan pengguna (mempercepat Unduh Pengguna)';

    public function handle(): int
    {
        $query = User::whereNotNull('default_password')->whereNotNull('password')
            ->when($this->option('sekolah'), fn ($q, $id) => $q->where('sekolah_id', $id))
            ->select(['user_id', 'password', 'default_password']);
        $sisa = 0;
        $query->chunkById(500, function ($users) use (&$sisa) {
            $sisa += $users->reject(fn ($u) => PasswordBawaan::tersimpan($u->password, $u->default_password))->count();
        }, 'user_id');
        if (!$sisa) {
            $this->info('Semua akun sudah tercatat.');
            return self::SUCCESS;
        }
        $this->info("Mengecek {$sisa} akun...");
        $bar = $this->output->createProgressBar($sisa);
        $query->chunkById(500, function ($users) use ($bar) {
            foreach ($users as $u) {
                if (!PasswordBawaan::tersimpan($u->password, $u->default_password)) {
                    PasswordBawaan::cek($u->password, $u->default_password);
                    $bar->advance();
                }
            }
        }, 'user_id');
        $bar->finish();
        $this->newLine();
        $this->info('Selesai.');
        return self::SUCCESS;
    }
}
