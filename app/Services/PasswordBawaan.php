<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * Apakah password pengguna masih password bawaan (users.default_password)?
 * bcrypt sengaja lambat (cost 12 ±250 ms per akun di server), jadi hasilnya di-cache per pasangan hash+bawaan —
 * ganti password = hash baru = kunci cache baru, sehingga cache tidak pernah basi dan disimpan selamanya.
 * Saat password plain diketahui (generate, reset, Password PTK, ganti password) hasilnya dicatat langsung lewat
 * ingat() tanpa bcrypt; akun lama diisi sekali lewat `php artisan pengguna:cek-password-bawaan`.
 * Dipakai /pengaturan/pengguna (daftar + unduh Excel) dan /referensi/peserta-didik (status password).
 * Hash password TIDAK dikirim ke browser.
 */
class PasswordBawaan
{
    public static function cek(?string $hash, ?string $bawaan): bool
    {
        if (!$hash || !$bawaan) {
            return false;
        }
        return Cache::rememberForever(self::kunci($hash, $bawaan), function () use ($hash, $bawaan) {
            try {
                return Hash::check($bawaan, $hash);
            } catch (\Throwable $e) {
                return false;
            }
        });
    }

    /** Sudah ada di cache? (dipakai perintah pengisi cache untuk melewati akun yang sudah dicek) */
    public static function tersimpan(?string $hash, ?string $bawaan): bool
    {
        return $hash && $bawaan && Cache::has(self::kunci($hash, $bawaan));
    }

    /** Catat hasil tanpa bcrypt ketika password plain sedang diketahui. Non-kritis: gagal cache tidak mengganggu. */
    public static function ingat(?string $hash, ?string $bawaan, bool $sama): void
    {
        if (!$hash || !$bawaan) {
            return;
        }
        try {
            Cache::forever(self::kunci($hash, $bawaan), $sama);
        } catch (\Throwable $e) {
            // abaikan: nanti dihitung ulang oleh cek()
        }
    }

    private static function kunci(string $hash, string $bawaan): string
    {
        return 'pengguna:password-bawaan:' . sha1($hash . '|' . $bawaan);
    }
}
