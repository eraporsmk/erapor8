<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

class TempDatabaseInspector
{
    public function __construct(
        private readonly BackupArchiveService $backupArchiveService,
        private readonly PostgresRestoreService $postgresRestoreService
    ) {
    }

    public function generateTempDatabaseName(): string
    {
        return 'erapor_tmp_' . Str::lower(Str::random(10));
    }

    public function buildCreateDatabaseSql(string $databaseName): string
    {
        $this->assertSafeDatabaseName($databaseName);

        return 'CREATE DATABASE "' . $databaseName . '"';
    }

    public function buildDropDatabaseSql(string $databaseName): string
    {
        $this->assertSafeDatabaseName($databaseName);

        return 'DROP DATABASE IF EXISTS "' . $databaseName . '"';
    }

    /**
     * Load a full_sql backup .zip into a temporary PostgreSQL database, execute $callback($tempConn),
     * and always drop the temporary database & extracted files afterwards.
     *
     * @template T
     * @param  callable(ConnectionInterface): T  $callback
     * @return T
     */
    public function withTempDatabaseFromZip(string $zipPath, callable $callback): mixed
    {
        $info = $this->backupArchiveService->inspectZip($zipPath);
        if (!$info['valid'] || $info['type'] !== 'full_sql' || $info['sql_entry'] === null) {
            throw new RuntimeException($info['message'] ?: 'Berkas backup penuh tidak valid.');
        }

        $baseConnName = config('database.default', 'pgsql');
        $pgConfig = config('database.connections.' . $baseConnName);
        if (!is_array($pgConfig) || ($pgConfig['driver'] ?? null) !== 'pgsql') {
            $pgConfig = config('database.connections.pgsql');
            $baseConnName = 'pgsql';
        }
        if (!is_array($pgConfig) || ($pgConfig['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException('Inspeksi berkas SQL penuh hanya didukung pada koneksi PostgreSQL.');
        }

        $tempDir = storage_path('app/backup-temp/inspect-' . Str::random(10));
        File::ensureDirectoryExists($tempDir);
        $tempDbName = $this->generateTempDatabaseName();
        $tempConnName = 'pgsql_inspect_' . Str::random(8);
        $dbCreated = false;

        try {
            $sqlPath = $this->extractSqlEntry($zipPath, $info['sql_entry'], $tempDir);

            try {
                DB::connection($baseConnName)->statement($this->buildCreateDatabaseSql($tempDbName));
                $dbCreated = true;
            } catch (Throwable $e) {
                throw new RuntimeException(
                    'Gagal membuat database sementara PostgreSQL (pastikan user DB memiliki izin CREATEDB). Detail: ' . $e->getMessage(),
                    0,
                    $e
                );
            }

            $tempConfig = $pgConfig;
            $tempConfig['database'] = $tempDbName;
            $this->runPsqlIntoDatabase($tempConfig, $sqlPath);

            config(['database.connections.' . $tempConnName => $tempConfig]);
            DB::purge($tempConnName);

            return $callback(DB::connection($tempConnName));
        } finally {
            DB::purge($tempConnName);

            if ($dbCreated) {
                try {
                    DB::connection($baseConnName)->select(
                        'SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = ? AND pid <> pg_backend_pid()',
                        [$tempDbName]
                    );
                } catch (Throwable) {
                    // Ignore termination errors; drop attempt follows.
                }

                try {
                    DB::connection($baseConnName)->statement($this->buildDropDatabaseSql($tempDbName));
                } catch (Throwable) {
                    // Best-effort cleanup.
                }
            }

            File::deleteDirectory($tempDir);
        }
    }

    private function assertSafeDatabaseName(string $name): void
    {
        if (preg_match('/^[a-z0-9_]+$/', $name) !== 1) {
            throw new RuntimeException('Nama database sementara tidak valid.');
        }
    }

    private function extractSqlEntry(string $zipPath, string $sqlEntry, string $tempDir): string
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Berkas .zip tidak dapat dibuka.');
        }

        try {
            $stream = $zip->getStream($sqlEntry);
            if ($stream === false) {
                throw new RuntimeException("File SQL {$sqlEntry} tidak dapat dibaca dari arsip.");
            }

            $sqlPath = $tempDir . DIRECTORY_SEPARATOR . 'dump.sql';
            $out = fopen($sqlPath, 'wb');
            if ($out === false) {
                fclose($stream);
                throw new RuntimeException('Gagal menyiapkan berkas SQL sementara.');
            }

            stream_copy_to_stream($stream, $out);
            fclose($stream);
            fclose($out);

            return $sqlPath;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  array<string, mixed>  $pgConfig
     */
    private function runPsqlIntoDatabase(array $pgConfig, string $sqlPath): void
    {
        $psql = $this->postgresRestoreService->findPsqlBinary();
        $args = $this->postgresRestoreService->buildPsqlArguments($pgConfig, $sqlPath);
        $env = [];
        if (isset($pgConfig['password']) && $pgConfig['password'] !== '') {
            $env['PGPASSWORD'] = (string) $pgConfig['password'];
        }

        $process = new Process(array_merge([$psql], $args), null, $env, null, null);
        $process->run();

        if (!$process->isSuccessful()) {
            $err = trim($process->getErrorOutput() ?: $process->getOutput());
            throw new RuntimeException('Gagal memuat dump SQL ke database sementara: ' . ($err !== '' ? $err : 'kode keluar ' . $process->getExitCode()));
        }
    }
}
