<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class SemesterBackupService
{
    public const FORMAT_VERSION = 'semester-bundle-v1';

    public function __construct(
        private readonly SemesterGraphService $graphService
    ) {
    }

    /**
     * Export 1 or more semesters into a portable, pure-PHP zip bundle (Windows & Linux compatible).
     *
     * @param  list<string>  $semesterIds
     * @return array{zip: string, semesters: list<string>, rows: int, size: int, summary: list<array<string, mixed>>}
     */
    public function exportSemestersToZip(array $semesterIds, string $outputDir, ?ConnectionInterface $conn = null): array
    {
        $semesterIds = array_values(array_unique(array_filter(array_map('strval', $semesterIds))));
        if ($semesterIds === []) {
            throw new RuntimeException('Minimal satu semester harus dipilih untuk backup per-semester.');
        }

        $conn ??= DB::connection();
        File::ensureDirectoryExists($outputDir);

        $available = collect($this->graphService->listAvailableSemesters($conn))
            ->keyBy('semester_id');

        $summary = [];
        foreach ($semesterIds as $id) {
            if ($available->has($id)) {
                $summary[] = $available->get($id);
            } else {
                $summary[] = [
                    'semester_id' => $id,
                    'nama' => $id,
                    'rombel_count' => 0,
                    'nilai_count' => 0,
                ];
            }
        }

        $bundleData = $this->graphService->extractBundleData($conn, $semesterIds);
        $totalRows = 0;
        foreach (['master', 'semester'] as $section) {
            foreach ($bundleData[$section] as $rows) {
                $totalRows += count($rows);
            }
        }

        $label = count($semesterIds) <= 2
            ? implode('-', $semesterIds)
            : $semesterIds[0] . '-dan-' . (count($semesterIds) - 1) . '-lainnya';
        $safeLabel = preg_replace('/[^a-zA-Z0-9_\-]/', '', $label) ?: 'semester';
        $zipPath = rtrim($outputDir, '/\\') . DIRECTORY_SEPARATOR
            . sprintf('erapor-semester-%s-%s.zip', $safeLabel, date('Y-m-d-H-i-s'));

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Berkas ZIP backup per-semester tidak bisa dibuat di ' . $outputDir);
        }

        $manifest = [
            'format' => self::FORMAT_VERSION,
            'app_version' => function_exists('getAppVersion') ? getAppVersion() : null,
            'semesters' => $semesterIds,
            'summary' => $summary,
            'total_rows' => $totalRows,
            'created_at' => date('c'),
        ];

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        foreach (['master', 'semester'] as $section) {
            foreach ($bundleData[$section] as $table => $rows) {
                $entryName = 'data/' . $section . '/' . $table . '.json';
                $zip->addFromString(
                    $entryName,
                    json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)
                );
            }
        }

        $zip->close();

        return [
            'zip' => $zipPath,
            'semesters' => $semesterIds,
            'rows' => $totalRows,
            'size' => is_file($zipPath) ? (int) filesize($zipPath) : 0,
            'summary' => $summary,
        ];
    }

    /**
     * Read and decode a semester-bundle-v1 zip archive into master/semester arrays.
     *
     * @return array{manifest: array<string, mixed>, master: array<string, list<array<string, mixed>>>, semester: array<string, list<array<string, mixed>>>}
     */
    public function readBundleFromZip(string $zipPath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Berkas .zip per-semester tidak dapat dibuka.');
        }

        try {
            $rawManifest = $zip->getFromName('manifest.json');
            $manifest = is_string($rawManifest) ? json_decode($rawManifest, true) : null;
            if (!is_array($manifest) || ($manifest['format'] ?? null) !== self::FORMAT_VERSION) {
                throw new RuntimeException('Manifest paket backup per-semester tidak valid.');
            }

            $master = [];
            $semester = [];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if (!str_ends_with($name, '.json')) {
                    continue;
                }
                if (preg_match('#^data/(master|semester)/(.+)\.json$#', $name, $m) !== 1) {
                    continue;
                }
                $section = $m[1];
                $table = $m[2];
                $raw = $zip->getFromIndex($i);
                $decoded = is_string($raw) ? json_decode($raw, true) : null;
                if (!is_array($decoded)) {
                    throw new RuntimeException("Data JSON rusak pada entri {$name}.");
                }
                if ($section === 'master') {
                    $master[$table] = $decoded;
                } else {
                    $semester[$table] = $decoded;
                }
            }

            return [
                'manifest' => $manifest,
                'master' => $master,
                'semester' => $semester,
            ];
        } finally {
            $zip->close();
        }
    }
}
