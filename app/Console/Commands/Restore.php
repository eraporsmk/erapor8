<?php

namespace App\Console\Commands;

use App\Services\BackupArchiveService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class Restore extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:restore';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Restore database backup with archive validation and pre-restore safety net';

    /**
     * Execute the console command.
     */
    public function handle(BackupArchiveService $backupArchiveService): int
    {
        $folder = strtolower(str_replace(' ', '-', config('app.name')));
        $backupDir = storage_path('app/private/' . $folder);
        $targetZip = $backupArchiveService->findLatestBackupZip($backupDir);

        if ($targetZip === null) {
            $this->error("Berkas backup .zip tidak ditemukan di {$backupDir}.");
            return self::FAILURE;
        }

        $validation = $backupArchiveService->validateZip($targetZip);
        if (!$validation['valid']) {
            $this->error($validation['message']);
            $this->error("Restore dibatalkan untuk mencegah kehilangan data. Berkas: {$targetZip}");
            return self::FAILURE;
        }

        Storage::deleteDirectory('app/backup-temp');
        $safetyFilename = 'safety-pre-restore-' . date('Y-m-d-H-i-s') . '.zip';
        $this->info('Membuat backup darurat sementara sebelum restore...');
        $safetyExit = $this->call('backup:run', [
            '--only-db' => true,
            '--disable-notifications' => true,
            '--filename' => $safetyFilename,
        ]);

        $safetyPath = $backupDir . DIRECTORY_SEPARATOR . $safetyFilename;
        if ($safetyExit !== 0) {
            $this->warn('Backup darurat gagal dibuat, namun berkas target valid. Melanjutkan proses restore...');
        }

        $backupOption = $folder . '/' . basename($targetZip);
        $restoreExit = $this->call('backup:restore', [
            '--backup' => $backupOption,
            '--no-interaction' => true,
            '--reset' => true,
        ]);

        if ($restoreExit !== 0) {
            $this->error('Proses backup:restore gagal!');
            if (is_file($safetyPath)) {
                $this->warn("Backup darurat sebelum restore tetap disimpan di: {$safetyPath}");
            }
            return self::FAILURE;
        }

        $this->call('app:update');

        if (is_file($safetyPath)) {
            File::delete($safetyPath);
        }

        return self::SUCCESS;
    }
}
