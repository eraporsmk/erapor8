<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class RestoreCommandValidationTest extends TestCase
{
    public function test_app_restore_aborts_when_latest_zip_is_invalid(): void
    {
        $folder = strtolower(str_replace(' ', '-', config('app.name')));
        $backupDir = storage_path('app/private/' . $folder);
        File::ensureDirectoryExists($backupDir);

        $badZip = $backupDir . DIRECTORY_SEPARATOR . 'test_invalid_restore_' . uniqid() . '.zip';
        $zip = new ZipArchive();
        $zip->open($badZip, ZipArchive::CREATE);
        $zip->addFromString('database/PG_VERSION', '9.6');
        $zip->close();
        touch($badZip, time() + 3600);

        try {
            $exitCode = Artisan::call('app:restore');
            $this->assertNotSame(0, $exitCode);
            $this->assertStringContainsString('db-dumps', Artisan::output());
        } finally {
            @unlink($badZip);
        }
    }
}
