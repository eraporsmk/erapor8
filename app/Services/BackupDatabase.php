<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Backup database e-Rapor ke ZIP di folder backup aplikasi (storage/app/private/{nama-aplikasi}), yaitu folder yang
 * sama dengan daftar di Pengaturan → Backup/Restore, sehingga bisa diunduh/di-restore dari sana.
 *
 * Dua jalur, otomatis:
 * 1. pg_dump (spatie/laravel-backup) bila PHP boleh menjalankan program (proc_open). Di Windows installer pg_dump ada
 *    di C:\eRaporSMK\pgsql\bin (config/database.php → dump_binary_path).
 * 2. Bila jalur 1 gagal / tidak tersedia → App\Services\DumpPostgres (murni PHP lewat PDO).
 *
 * Hasil SELALU diperiksa: ZIP harus ada, terbaca, dan berisi dump .sql yang tidak kosong. Backup yang "berhasil" tapi
 * kosong dianggap gagal, supaya tidak ada rasa aman palsu.
 */
class BackupDatabase
{
    /** Folder backup (path absolut). */
    public function folder(): string
    {
        // Sama dengan nama backup spatie (config/backup.php), dipakai juga oleh backup:restore.
        $nama = config('backup.backup.name') ?: strtolower(str_replace(' ', '-', config('app.name')));
        $folder = storage_path('app/private/'.$nama);

        return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $folder);
    }

    /**
     * Jalankan backup. Mengembalikan:
     *   berkas (path absolut ZIP), ukuran (byte), jalur ('pg_dump' | 'PHP'), catatan (string[]), output (string[]).
     * Melempar RuntimeException berisi semua alasan bila kedua jalur gagal.
     */
    public function jalankan(): array
    {
        $folder = $this->folder();
        File::ensureDirectoryExists($folder, 0775);
        File::deleteDirectory(storage_path('app/backup-temp'));
        $catatan = [];

        if (function_exists('proc_open')) {
            $sebelum = $this->daftarZip($folder);
            try {
                $kode = Artisan::call('backup:run', ['--only-db' => true, '--disable-notifications' => true]);
                $output = $this->barisOutput(Artisan::output());
                $baru = array_values(array_diff($this->daftarZip($folder), $sebelum));
                if ($kode === 0 && $baru) {
                    $berkas = end($baru);
                    $this->periksa($berkas);

                    return [
                        'berkas' => $berkas,
                        'ukuran' => filesize($berkas),
                        'jalur' => 'pg_dump',
                        'catatan' => $catatan,
                        'output' => $output,
                    ];
                }
                $alasan = $kode !== 0 ? 'kode keluar '.$kode : 'berkas ZIP tidak terbentuk';
                $catatan[] = 'pg_dump gagal ('.$alasan.'): '.Str::limit(implode(' ', array_slice($output, -3)), 200).' → dialihkan ke backup PHP.';
                foreach ($baru as $sisa) {
                    @unlink($sisa); // ZIP setengah jadi
                }
            } catch (Throwable $e) {
                $catatan[] = 'pg_dump tidak bisa dijalankan ('.Str::limit($e->getMessage(), 200).') → dialihkan ke backup PHP.';
            }
        } else {
            $catatan[] = 'PHP tidak boleh menjalankan pg_dump (proc_open dimatikan) → memakai backup PHP.';
        }

        try {
            $hasil = app(DumpPostgres::class)->backupZip($folder);
            $this->periksa($hasil['zip']);

            return [
                'berkas' => $hasil['zip'],
                'ukuran' => $hasil['ukuran'],
                'jalur' => 'PHP',
                'catatan' => $catatan,
                'output' => [
                    'Database: '.$hasil['tabel'].' tabel, '.$hasil['view'].' view, '.number_format($hasil['baris'], 0, ',', '.').' baris data.',
                ],
            ];
        } catch (Throwable $e) {
            Log::error('Backup database gagal', ['catatan' => $catatan, 'error' => $e->getMessage()]);
            $catatan[] = 'Backup PHP gagal: '.Str::limit($e->getMessage(), 300);
            throw new RuntimeException(implode("\n", $catatan), 0, $e);
        }
    }

    /** Awalan nama berkas yang diunggah lewat Pengaturan → Backup/Restore. */
    public const AWALAN_UNGGAHAN = 'unggah-';

    /**
     * Berkas backup di folder backup, terbaru (waktu berkas) di atas.
     * @return array<int, array{nama: string, path: string, ukuran: int, waktu: int, asal: string}>
     */
    public function daftar(): array
    {
        $asal = $this->asal();
        $daftar = [];
        foreach (glob($this->folder().DIRECTORY_SEPARATOR.'*.zip') ?: [] as $f) {
            $nama = basename($f);
            $daftar[] = [
                'nama' => $nama,
                'path' => $f,
                'ukuran' => filesize($f),
                'waktu' => filemtime($f),
                'asal' => $asal[$nama] ?? (str_starts_with($nama, self::AWALAN_UNGGAHAN) ? 'Unggahan' : 'Backup manual'),
            ];
        }
        usort($daftar, fn ($a, $b) => [$b['waktu'], $b['nama']] <=> [$a['waktu'], $a['nama']]);

        return $daftar;
    }

    /**
     * Asal berkas backup menurut storage/logs/update.log: [nama.zip => keterangan].
     * app:update mencatat "STATUS | ... | backup: NAMA.zip"; restore mencatat backup "sebelum restore".
     */
    public function asal(): array
    {
        $log = storage_path('logs/update.log');
        if (!is_file($log)) {
            return [];
        }
        $asal = [];
        foreach (file($log, FILE_IGNORE_NEW_LINES) ?: [] as $baris) {
            if (preg_match('/^\[[^\]]+\] ([^|]+?) \|.*backup: ([^\s|]+\.zip)/', $baris, $m)) {
                $asal[$m[2]] = str_contains($m[1], 'RESTORE') ? 'Sebelum restore' : 'Sebelum app:update';
            }
        }

        return $asal;
    }

    /** ZIP harus terbaca dan berisi minimal satu berkas .sql yang tidak kosong. */
    private function periksa(string $berkas): void
    {
        if (!is_file($berkas) || filesize($berkas) === 0) {
            throw new RuntimeException('Berkas backup tidak terbentuk atau kosong: '.$berkas);
        }
        $zip = new ZipArchive();
        if ($zip->open($berkas, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Berkas backup rusak (ZIP tidak bisa dibuka): '.$berkas);
        }
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $info = $zip->statIndex($i);
                if ($info && str_ends_with(strtolower($info['name']), '.sql') && $info['size'] > 0) {
                    return;
                }
            }
        } finally {
            $zip->close();
        }
        throw new RuntimeException('Berkas backup tidak berisi dump database (.sql): '.$berkas);
    }

    /** @return string[] path absolut ZIP di folder (urut nama = urut waktu). */
    private function daftarZip(string $folder): array
    {
        $daftar = glob(rtrim($folder, '/\\').DIRECTORY_SEPARATOR.'*.zip') ?: [];
        sort($daftar);

        return $daftar;
    }

    /** @return string[] */
    private function barisOutput(string $teks): array
    {
        return array_values(array_unique(array_filter(
            array_map('trim', preg_split('/\r\n|\r|\n/', $teks)),
            fn ($baris) => $baris !== '' && !Str::contains($baris, '#')
        )));
    }
}
