# Validasi & Safety Net Backup/Restore Database Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Mencegah hilangnya database akibat upload/restore berkas `.zip` yang tidak valid, serta menambahkan *safety net* backup sementara sebelum `app:restore` menjalankan `--reset`.

**Architecture:** Membuat `App\Services\BackupArchiveService` untuk memvalidasi isi `.zip` (wajib memiliki `db-dumps/*.sql` berukuran > 0 byte) dan mencari arsip backup terbaru. Service ini dipakai oleh `SettingController@upload_restore()` untuk menolak upload invalid dengan HTTP 422 (ditampilkan di `backup-restore.vue`), serta oleh `App\Console\Commands\Restore` untuk memvalidasi arsip sebelum membuat snapshot sementara (`--only-db`) dan menjalankan `backup:restore --reset`.

**Tech Stack:** Laravel 11 (PHP 8.2), `ZipArchive`, `spatie/laravel-backup` & `wnx/laravel-backup-restore`, Vue 3 + Vuetify (`backup-restore.vue`), PHPUnit.

---

### Task 1: Buat `BackupArchiveService` untuk Validasi Arsip `.zip` Backup

**Files:**
- Create: `app/Services/BackupArchiveService.php`
- Test: `tests/Unit/BackupArchiveServiceTest.php`

**Step 1: Write the failing test**

```php
<?php

namespace Tests\Unit;

use App\Services\BackupArchiveService;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class BackupArchiveServiceTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'erapor_zip_test_' . uniqid();
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempDir);
        parent::tearDown();
    }

    public function test_accepts_zip_containing_non_empty_sql_in_db_dumps(): void
    {
        $zipPath = $this->tempDir . DIRECTORY_SEPARATOR . 'valid.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('db-dumps/pgsql-windows.sql', 'SELECT 1;');
        $zip->close();

        $service = new BackupArchiveService();
        $result = $service->validateZip($zipPath);

        $this->assertTrue($result['valid']);
        $this->assertSame('db-dumps/pgsql-windows.sql', $result['sql_entry']);
    }

    public function test_rejects_zip_without_db_dumps_sql(): void
    {
        $zipPath = $this->tempDir . DIRECTORY_SEPARATOR . 'raw-db.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('database/PG_VERSION', '9.6');
        $zip->close();

        $service = new BackupArchiveService();
        $result = $service->validateZip($zipPath);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('db-dumps', $result['message']);
    }

    public function test_rejects_zip_with_empty_sql_file(): void
    {
        $zipPath = $this->tempDir . DIRECTORY_SEPARATOR . 'empty-sql.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('db-dumps/pgsql-windows.sql', '');
        $zip->close();

        $service = new BackupArchiveService();
        $result = $service->validateZip($zipPath);

        $this->assertFalse($result['valid']);
    }

    public function test_finds_latest_zip_file_in_directory(): void
    {
        $older = $this->tempDir . DIRECTORY_SEPARATOR . 'old.zip';
        $newer = $this->tempDir . DIRECTORY_SEPARATOR . 'new.zip';
        file_put_contents($older, 'a');
        touch($older, time() - 60);
        file_put_contents($newer, 'b');
        touch($newer, time());

        $service = new BackupArchiveService();
        $this->assertSame($newer, $service->findLatestBackupZip($this->tempDir));
    }
}
```

**Step 2: Run test to verify it fails**

Run: `C:\eRaporSMK\php\php.exe vendor/bin/phpunit tests/Unit/BackupArchiveServiceTest.php`
Expected: FAIL with `Class "App\Services\BackupArchiveService" not found`.

**Step 3: Write minimal implementation**

```php
<?php

namespace App\Services;

use ZipArchive;

class BackupArchiveService
{
    /**
     * Validate that a zip archive is a valid Laravel backup containing a non-empty SQL dump in db-dumps/.
     *
     * @return array{valid: bool, message: string, sql_entry: ?string}
     */
    public function validateZip(string $zipPath): array
    {
        if (!is_file($zipPath)) {
            return [
                'valid' => false,
                'message' => 'Berkas backup tidak ditemukan.',
                'sql_entry' => null,
            ];
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return [
                'valid' => false,
                'message' => 'Berkas .zip tidak dapat dibuka atau rusak.',
                'sql_entry' => null,
            ];
        }

        $foundSql = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                continue;
            }
            $name = str_replace('\\', '/', $stat['name']);
            if (preg_match('#^db-dumps/[^/]+\.sql$#i', $name) === 1 && ($stat['size'] ?? 0) > 0) {
                $foundSql = $name;
                break;
            }
        }

        $zip->close();

        if ($foundSql === null) {
            return [
                'valid' => false,
                'message' => 'Berkas .zip tidak valid. Harus berisi file .sql di dalam folder db-dumps/ (hasil fitur Backup e-Rapor SMK, bukan zip folder database mentah).',
                'sql_entry' => null,
            ];
        }

        return [
            'valid' => true,
            'message' => 'Berkas backup valid.',
            'sql_entry' => $foundSql,
        ];
    }

    /**
     * Return the full path to the most recently modified .zip file in a backup directory.
     */
    public function findLatestBackupZip(string $directory): ?string
    {
        if (!is_dir($directory)) {
            return null;
        }

        $files = glob(rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . '*.zip') ?: [];
        if ($files === []) {
            return null;
        }

        usort($files, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));

        return $files[0];
    }
}
```

**Step 4: Run test to verify it passes**

Run: `C:\eRaporSMK\php\php.exe vendor/bin/phpunit tests/Unit/BackupArchiveServiceTest.php`
Expected: PASS (4 tests, 5 assertions).

**Step 5: Commit**

```bash
git add app/Services/BackupArchiveService.php tests/Unit/BackupArchiveServiceTest.php
git commit -m "feat: add BackupArchiveService to validate backup zip contents"
```

---

### Task 2: Validasi Isi `.zip` di `SettingController@upload_restore`

**Files:**
- Modify: `app/Http/Controllers/SettingController.php:826-837`
- Test: `tests/Feature/UploadRestoreValidationTest.php`

**Step 1: Write the failing test**

```php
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
```

**Step 2: Run test to verify it fails**

Run: `C:\eRaporSMK\php\php.exe vendor/bin/phpunit tests/Feature/UploadRestoreValidationTest.php`
Expected: FAIL (no `ValidationException` thrown for invalid zip content).

**Step 3: Update `SettingController::upload_restore`**

Edit `app/Http/Controllers/SettingController.php` (import `App\Services\BackupArchiveService` and `Illuminate\Validation\ValidationException` at top):
```php
    public function upload_restore(BackupArchiveService $backupArchiveService){
        request()->validate(
            [
                'zip_file' => 'required|mimes:zip',
            ],
            [
                'zip_file.required' => 'Berkas Database tidak boleh kosong.',
                'zip_file.mimes' => 'Berkas Database harus berekstensi .ZIP',
            ]
        );
        $validation = $backupArchiveService->validateZip(request()->zip_file->getRealPath());
        if (!$validation['valid']) {
            throw ValidationException::withMessages([
                'zip_file' => [$validation['message']],
            ]);
        }
        $file = request()->zip_file->store($this->folder, 'local');
    }
```

**Step 4: Run test to verify it passes**

Run: `C:\eRaporSMK\php\php.exe vendor/bin/phpunit tests/Feature/UploadRestoreValidationTest.php`
Expected: PASS.

**Step 5: Commit**

```bash
git add app/Http/Controllers/SettingController.php tests/Feature/UploadRestoreValidationTest.php
git commit -m "feat: validate zip contents in SettingController upload_restore"
```

---

### Task 3: Tampilkan Error Validasi Upload di `backup-restore.vue` & Build Assets

**Files:**
- Modify: `resources/js/pages/pengaturan/backup-restore.vue:58-78`

**Step 1: Update `uploadFile` in `resources/js/pages/pengaturan/backup-restore.vue`**

Ensure `errors.value.zip_file` is cleared when a new upload starts, and populated from `error?.data?.errors?.zip_file` when HTTP 422 is returned:
```js
const uploadFile = async () => {
  if (!form.value.zip_file) return;
  errors.value.zip_file = null;
  uploading.value = true;
  progress.value = 0;
  const formData = new FormData();
  formData.append("zip_file", form.value.zip_file);
  try {
    await $api('/setting/upload-restore', {
      method: 'POST',
      body: formData,
      onUploadProgress: (progressEvent) => {
        progress.value = Math.round(
          (progressEvent.loaded * 100) / progressEvent.total
        );
      },
    })
  } catch (error) {
    errors.value.zip_file = error?.data?.errors?.zip_file ?? ['Gagal mengunggah berkas backup.'];
    console.error(error);
  } finally {
    form.value.zip_file = null
    uploading.value = false
    await fetchData();
  }
}
```

**Step 2: Build frontend assets**

Run: `npm run build`
Expected: Vite build succeeds with exit code 0.

**Step 3: Commit**

```bash
git add resources/js/pages/pengaturan/backup-restore.vue public/build
git commit -m "fix: surface upload_restore validation errors in backup-restore UI"
```

---

### Task 4: Pre-Check & Safety Net Backup Sementara di `app/Console/Commands/Restore.php`

**Files:**
- Modify: `app/Console/Commands/Restore.php`
- Test: `tests/Feature/RestoreCommandValidationTest.php`

**Step 1: Write the failing test**

```php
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
```

**Step 2: Run test to verify it fails**

Run: `C:\eRaporSMK\php\php.exe vendor/bin/phpunit tests/Feature/RestoreCommandValidationTest.php`
Expected: FAIL (attempts `backup:restore` without pre-check).

**Step 3: Implement pre-check & safety-net backup in `app/Console/Commands/Restore.php`**

```php
<?php

namespace App\Console\Commands;

use App\Services\BackupArchiveService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class Restore extends Command
{
    protected $signature = 'app:restore';
    protected $description = 'Restore database backup with archive validation and pre-restore safety net';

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
```

**Step 4: Run tests to verify all pass**

Run: `C:\eRaporSMK\php\php.exe vendor/bin/phpunit tests/Unit/BackupArchiveServiceTest.php tests/Feature/UploadRestoreValidationTest.php tests/Feature/RestoreCommandValidationTest.php`
Expected: PASS (all tests passing).

**Step 5: Commit**

```bash
git add app/Console/Commands/Restore.php tests/Feature/RestoreCommandValidationTest.php
git commit -m "feat: add pre-check and temporary safety-net backup to app:restore"
```
