<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * Apakah password pengguna masih password bawaan (users.default_password)?
 * bcrypt sengaja lambat (±50 ms), jadi hasilnya di-cache per pasangan hash+bawaan — ganti password = hash baru =
 * kunci cache baru. Dipakai /pengaturan/pengguna dan /referensi/peserta-didik (status password), kunci cache sama.
 * Hash password TIDAK dikirim ke browser; dulu browser mencocokkan sendiri (bcryptjs) per baris per render.
 */
class PasswordBawaan
{
    public static function cek(?string $hash, ?string $bawaan): bool
    {
        if (!$hash || !$bawaan) {
            return false;
        }
        return Cache::remember('pengguna:password-bawaan:' . sha1($hash . '|' . $bawaan), now()->addDays(30), function () use ($hash, $bawaan) {
            try {
                return Hash::check($bawaan, $hash);
            } catch (\Throwable $e) {
                return false;
            }
        });
    }
}
