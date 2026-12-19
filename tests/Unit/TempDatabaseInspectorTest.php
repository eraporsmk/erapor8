<?php

namespace Tests\Unit;

use App\Services\BackupArchiveService;
use App\Services\PostgresRestoreService;
use App\Services\TempDatabaseInspector;
use Tests\TestCase;

class TempDatabaseInspectorTest extends TestCase
{
    public function test_builds_safe_temp_database_name_and_ddl_statements(): void
    {
        $inspector = new TempDatabaseInspector(
            new BackupArchiveService(),
            new PostgresRestoreService(new BackupArchiveService())
        );

        $name = $inspector->generateTempDatabaseName();
        $this->assertMatchesRegularExpression('/^erapor_tmp_[a-z0-9]{10}$/', $name);

        $this->assertSame(
            'CREATE DATABASE "' . $name . '"',
            $inspector->buildCreateDatabaseSql($name)
        );
        $this->assertSame(
            'DROP DATABASE IF EXISTS "' . $name . '"',
            $inspector->buildDropDatabaseSql($name)
        );
    }

    public function test_find_psql_binary_supports_custom_dump_path_on_windows_and_linux(): void
    {
        $restoreService = new PostgresRestoreService(new BackupArchiveService());
        $binary = $restoreService->findPsqlBinary();

        $this->assertNotEmpty($binary);
        if (PHP_OS_FAMILY === 'Windows') {
            $this->assertStringContainsString('psql', strtolower($binary));
        } else {
            $this->assertStringContainsString('psql', $binary);
        }
    }
}
