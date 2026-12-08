<?php

namespace Tests\Feature;

use App\Http\Controllers\SettingController;
use App\Services\BackupArchiveService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class UploadRestoreValidationTest extends TestCase
{
    public function test_upload_restore_rejects_zip_without_db_dumps_sql(): void
    {
        Storage::fake('local');

        $tmpZip = tempnam(sys_get_temp_dir(), 'bad_zip_') . '.zip';
        $zip = new ZipArchive();
        $zip->open($tmpZip, ZipArchive::CREATE);
        $zip->addFromString('database/PG_VERSION', '9.6');
        $zip->close();

        $uploadedFile = new UploadedFile($tmpZip, 'database.zip', 'application/zip', null, true);
        $request = Request::create('/api/setting/upload-restore', 'POST', [], [], ['zip_file' => $uploadedFile]);
        $this->app->instance('request', $request);

        $controller = new SettingController();

        $this->expectException(ValidationException::class);
        try {
            $controller->upload_restore(app(BackupArchiveService::class));
        } finally {
            @unlink($tmpZip);
        }
    }
}
