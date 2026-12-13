<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\BackupDatabase;
use Throwable;

/**
 * Perintah restore baru (app:restore lama tetap ada dan tidak diubah), terutama untuk memulihkan berkas ZIP hasil
 * backup otomatis `php artisan app:update`.
 *
 * Memulihkan database dari berkas backup (ZIP di storage/app/private/{nama-aplikasi}, yaitu daftar di Pengaturan >
 * Backup/Restore, termasuk berkas yang diunggah di sana).
 *
 * Pengaman: berkas DIPILIH sendiri dari daftar (bukan ditebak "yang terakhir"), konfirmasi bawaan "tidak", dan
 * database yang sekarang DIBACKUP dulu supaya salah pilih berkas masih bisa dikembalikan.
 */
class RestoreBackup extends Command
{
    protected $signature = 'app:restore-backup
        {berkas? : Nama berkas backup (.zip). Kosongkan untuk memilih dari daftar}
        {--db-lewat : Jangan backup database yang sekarang sebelum restore (tidak disarankan)}';

    protected $description = 'Restore database dari berkas ZIP hasil backup app:update (atau backup lain, pilih dari daftar). Database sekarang dibackup dulu. Opsi: --db-lewat';

    protected $help = <<<'TXT'
Untuk mengembalikan database dari berkas ZIP yang dibuat otomatis oleh
`php artisan app:update` (backup sebelum update). Di daftar pilihan berkas itu
diberi tanda "backup sebelum app:update".

Bisa juga memulihkan backup lain di folder yang sama: tombol Backup di
Pengaturan > Backup/Restore, berkas yang diunggah di menu itu, dan backup
"sebelum restore" yang dibuat perintah ini.
Folder: storage/app/private/<nama-aplikasi>/

  php artisan app:restore-backup              Pilih berkas dari daftar
  php artisan app:restore-backup NAMA.zip     Langsung berkas tertentu
  php artisan app:restore-backup --db-lewat   Tanpa backup database sekarang

SELURUH isi database diganti dengan isi berkas backup. Data yang dibuat setelah
backup itu hilang, kecuali dari backup "sebelum restore" yang dibuat otomatis.
TXT;

    public function handle()
    {
        $layanan = app(BackupDatabase::class);
        $folder = $layanan->folder();
        $daftar = collect(glob($folder.DIRECTORY_SEPARATOR.'*.zip') ?: [])
            ->sortByDesc(fn ($f) => filemtime($f))
            ->values();
        if ($daftar->isEmpty()) {
            $this->error('Tidak ada berkas backup (.zip) di '.$folder);
            $this->line('Salin/unggah berkas backup ke folder itu (atau lewat Pengaturan > Backup/Restore), lalu ulangi.');
            return self::FAILURE;
        }

        $berkas = $this->pilihBerkas($daftar->all(), $folder);
        if (!$berkas) {
            return self::FAILURE;
        }

        $this->newLine();
        $this->line('<fg=red>'.str_repeat('=', 66).'</>');
        $this->line('<fg=white;bg=red;options=bold> PERHATIAN: SELURUH DATABASE AKAN DIGANTI </>');
        $this->line('<fg=red>'.str_repeat('=', 66).'</>');
        $this->line(' Database : '.config('database.connections.'.config('database.default').'.database'));
        $this->line(' Diganti  : '.basename($berkas).' ('.$this->ukuran(filesize($berkas)).', '.date('d-m-Y H:i', filemtime($berkas)).')');
        $this->line(' Data yang dibuat SETELAH backup itu akan hilang.');
        if (!$this->option('db-lewat')) {
            $this->line(' Database sekarang DIBACKUP dulu, supaya masih bisa dikembalikan.');
        }
        $this->line('<fg=red>'.str_repeat('=', 66).'</>');
        if (!$this->confirm('Ketik "yes" untuk melanjutkan restore', false)) {
            $this->info('Restore dibatalkan, database tidak diubah.');
            return self::SUCCESS;
        }

        if (!$this->option('db-lewat')) {
            $this->info('Membackup database sekarang (sebelum restore), mohon tunggu ...');
            try {
                $cadangan = $layanan->jalankan();
                $this->line('  OK: '.$cadangan['berkas']);
                @file_put_contents(storage_path('logs/update.log'), sprintf("[%s] SEBELUM RESTORE | %s | backup: %s\n",
                    now()->format('Y-m-d H:i:s'), 'akan dipulihkan dari '.basename($berkas), basename($cadangan['berkas'])), FILE_APPEND);
            } catch (Throwable $e) {
                $this->error('Backup database sekarang GAGAL, restore dibatalkan (database tidak diubah):');
                $this->line($e->getMessage());
                $this->line('Bila tetap ingin restore tanpa backup: php artisan app:restore-backup --db-lewat');
                return self::FAILURE;
            }
        }

        $this->info('Memulihkan database dari '.basename($berkas).' ...');
        $kode = $this->call('backup:restore', [
            '--backup' => basename($folder).'/'.basename($berkas),
            '--reset' => true,
            '--no-interaction' => true,
        ]);
        if ($kode !== self::SUCCESS) {
            $this->error('Restore GAGAL (kode '.$kode.'). Lihat pesan di atas.');
            if (isset($cadangan)) {
                $this->line('Database sebelum restore tersimpan di: '.$cadangan['berkas']);
                $this->line('Kembalikan dengan: php artisan app:restore-backup '.basename($cadangan['berkas']).' --db-lewat');
            }
            return self::FAILURE;
        }

        // Data baru saja dipulihkan DARI berkas backup, jadi tidak perlu dibackup lagi sebelum update.
        $this->info('Menyesuaikan database hasil restore dengan versi aplikasi ...');
        $this->call('app:update', ['--db-lewat' => true]);
        if (isset($cadangan)) {
            $this->line('Catatan: database sebelum restore tersimpan di '.$cadangan['berkas']);
        }
        return self::SUCCESS;
    }

    /** Berkas dari argumen, atau dipilih dari daftar (terbaru di atas). */
    private function pilihBerkas(array $daftar, string $folder): ?string
    {
        if ($nama = $this->argument('berkas')) {
            $berkas = $folder.DIRECTORY_SEPARATOR.basename($nama);
            if (!is_file($berkas)) {
                $this->error('Berkas '.basename($nama).' tidak ditemukan di '.$folder);
                return null;
            }
            return $berkas;
        }
        $asal = $this->asalBackup();
        $pilihan = [];
        foreach (array_slice($daftar, 0, 15) as $i => $f) {
            $pilihan[$i + 1] = basename($f).'  ('.date('d-m-Y H:i', filemtime($f)).', '.$this->ukuran(filesize($f)).')'
                .(isset($asal[basename($f)]) ? '  <- '.$asal[basename($f)] : '');
        }
        $dipilih = $this->choice('Pilih berkas backup yang akan dipulihkan (terbaru di atas)', $pilihan, 1);
        $nomor = array_search($dipilih, $pilihan, true);

        return $nomor === false ? null : $daftar[$nomor - 1];
    }

    /**
     * Asal berkas backup menurut storage/logs/update.log: [nama.zip => keterangan].
     * app:update mencatat "backup: NAMA.zip", perintah ini mencatat backup "sebelum restore".
     */
    private function asalBackup(): array
    {
        $log = storage_path('logs/update.log');
        if (!is_file($log)) {
            return [];
        }
        $asal = [];
        foreach (file($log, FILE_IGNORE_NEW_LINES) ?: [] as $baris) {
            if (preg_match('/\] (\S+(?: \S+)?) \|.*backup: ([^\s|]+\.zip)/', $baris, $m)) {
                $asal[$m[2]] = $m[1] === 'SEBELUM RESTORE' ? 'backup sebelum restore' : 'backup sebelum app:update';
            }
        }
        return $asal;
    }

    private function ukuran(int $byte): string
    {
        return number_format($byte / 1048576, 1, ',', '.').' MB';
    }
}
