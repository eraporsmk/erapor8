<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

        $semester = \App\Models\Semester::where('periode_aktif', 1)->first();
        $admin = $semester
            ? \App\Models\User::whereHasRole(['admin'], $semester->nama)->first()
            : null;
        if (! $admin) {
            @unlink($tmpZip);
            $this->markTestSkipped('Tidak ada user admin di database untuk pengujian.');
        }

        $uploadedFile = new UploadedFile($tmpZip, 'database.zip', 'application/zip', null, true);

        try {
            $response = $this->actingAs($admin, 'sanctum')->postJson('/api/setting/upload-restore', [
                'zip_file' => $uploadedFile,
            ]);

            $response->assertStatus(422)
                ->assertJsonValidationErrors(['zip_file']);
        } finally {
            @unlink($tmpZip);
        }
    }
}
