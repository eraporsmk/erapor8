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

    public function test_inspects_full_sql_and_semester_bundle_archives(): void
    {
        $fullZip = $this->tempDir . DIRECTORY_SEPARATOR . 'full.zip';
        $zip = new ZipArchive();
        $zip->open($fullZip, ZipArchive::CREATE);
        $zip->addFromString('db-dumps/pgsql-linux.sql', 'SELECT 1;');
        $zip->close();

        $bundleZip = $this->tempDir . DIRECTORY_SEPARATOR . 'bundle.zip';
        $zip = new ZipArchive();
        $zip->open($bundleZip, ZipArchive::CREATE);
        $zip->addFromString('manifest.json', json_encode([
            'format' => 'semester-bundle-v1',
            'semesters' => ['20252'],
            'summary' => [['semester_id' => '20252', 'rombel_count' => 10]],
        ]));
        $zip->addFromString('data/semester/rombongan_belajar.json', '[]');
        $zip->close();

        $service = new BackupArchiveService();

        $fullInfo = $service->inspectZip($fullZip);
        $this->assertTrue($fullInfo['valid']);
        $this->assertSame('full_sql', $fullInfo['type']);
        $this->assertSame('db-dumps/pgsql-linux.sql', $fullInfo['sql_entry']);
        $this->assertNull($fullInfo['manifest']);

        $bundleInfo = $service->inspectZip($bundleZip);
        $this->assertTrue($bundleInfo['valid']);
        $this->assertSame('semester_bundle', $bundleInfo['type']);
        $this->assertNull($bundleInfo['sql_entry']);
        $this->assertSame(['20252'], $bundleInfo['manifest']['semesters']);

        $validateBundle = $service->validateZip($bundleZip);
        $this->assertTrue($validateBundle['valid']);
    }
}
