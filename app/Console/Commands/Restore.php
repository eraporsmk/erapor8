<?php

namespace App\Console\Commands;

use App\Services\BackupArchiveService;
use App\Services\PostgresRestoreService;
use Illuminate\Console\Command;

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
    protected $description = 'Restore database backup with archive validation, strict ON_ERROR_STOP, and auto-rollback';

    /**
     * Execute the console command.
     */
    public function handle(
        BackupArchiveService $backupArchiveService,
        PostgresRestoreService $postgresRestoreService
    ): int {
        $folder = strtolower(str_replace(' ', '-', config('app.name')));
        $backupDir = storage_path('app/private/' . $folder);
        $targetZip = $backupArchiveService->findLatestBackupZip($backupDir);

        if ($targetZip === null) {
            $this->error("Berkas backup .zip tidak ditemukan di {$backupDir}.");
            return self::FAILURE;
        }

        $result = $postgresRestoreService->restoreFromZip(
            $targetZip,
            fn (string $msg) => $this->info($msg),
            true
        );

        if (!$result['success']) {
            $this->error($result['message']);
            return self::FAILURE;
        }

        $this->info($result['message']);
        return self::SUCCESS;
    }
}
