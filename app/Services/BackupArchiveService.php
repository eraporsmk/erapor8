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
