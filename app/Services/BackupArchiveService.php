<?php

namespace App\Services;

use ZipArchive;

class BackupArchiveService
{
    /**
     * Validate that a zip archive is a valid e-Rapor backup (full SQL dump or semester bundle).
     *
     * @return array{valid: bool, message: string, sql_entry: ?string}
     */
    public function validateZip(string $zipPath): array
    {
        $info = $this->inspectZip($zipPath);

        return [
            'valid' => $info['valid'],
            'message' => $info['message'],
            'sql_entry' => $info['sql_entry'],
        ];
    }

    /**
     * Inspect a zip archive and detect whether it is a full_sql dump or a semester_bundle package.
     *
     * @return array{
     *     valid: bool,
     *     type: 'full_sql'|'semester_bundle'|null,
     *     message: string,
     *     sql_entry: ?string,
     *     manifest: ?array<string, mixed>
     * }
     */
    public function inspectZip(string $zipPath): array
    {
        if (!is_file($zipPath)) {
            return [
                'valid' => false,
                'type' => null,
                'message' => 'Berkas backup tidak ditemukan.',
                'sql_entry' => null,
                'manifest' => null,
            ];
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return [
                'valid' => false,
                'type' => null,
                'message' => 'Berkas .zip tidak dapat dibuka atau rusak.',
                'sql_entry' => null,
                'manifest' => null,
            ];
        }

        $foundSql = null;
        $hasManifest = false;
        $hasSemesterData = false;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                continue;
            }
            $name = str_replace('\\', '/', $stat['name']);
            if ($foundSql === null && preg_match('#^db-dumps/[^/]+\.sql$#i', $name) === 1 && ($stat['size'] ?? 0) > 0) {
                $foundSql = $name;
            }
            if ($name === 'manifest.json' && ($stat['size'] ?? 0) > 0) {
                $hasManifest = true;
            }
            if (str_starts_with($name, 'data/') && str_ends_with($name, '.json')) {
                $hasSemesterData = true;
            }
        }

        if ($foundSql !== null) {
            $zip->close();

            return [
                'valid' => true,
                'type' => 'full_sql',
                'message' => 'Berkas backup penuh valid.',
                'sql_entry' => $foundSql,
                'manifest' => null,
            ];
        }

        if ($hasManifest && $hasSemesterData) {
            $rawManifest = $zip->getFromName('manifest.json');
            $zip->close();

            $decoded = is_string($rawManifest) ? json_decode($rawManifest, true) : null;
            if (
                is_array($decoded)
                && ($decoded['format'] ?? null) === 'semester-bundle-v1'
                && is_array($decoded['semesters'] ?? null)
                && $decoded['semesters'] !== []
            ) {
                return [
                    'valid' => true,
                    'type' => 'semester_bundle',
                    'message' => 'Berkas backup per-semester valid.',
                    'sql_entry' => null,
                    'manifest' => $decoded,
                ];
            }

            return [
                'valid' => false,
                'type' => null,
                'message' => 'Manifest pada paket backup per-semester tidak valid.',
                'sql_entry' => null,
                'manifest' => null,
            ];
        }

        $zip->close();

        return [
            'valid' => false,
            'type' => null,
            'message' => 'Berkas .zip tidak valid. Harus berisi file .sql di dalam folder db-dumps/ atau paket backup per-semester (manifest.json).',
            'sql_entry' => null,
            'manifest' => null,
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
