<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;

class SemesterGraphService
{
    private const CHUNK_SIZE = 400;

    /**
     * Master tables in parent-first insert order.
     * Existing rows in target DB are never overwritten (insertOrIgnore).
     *
     * @var array<string, string> table => primary key
     */
    private const MASTER_TABLES = [
        'sekolah' => 'sekolah_id',
        'guru' => 'guru_id',
        'gelar_ptk' => 'gelar_ptk_id',
        'peserta_didik' => 'peserta_didik_id',
        'users' => 'user_id',
        'jurusan_sp' => 'jurusan_sp_id',
        'dudi' => 'dudi_id',
        'mou' => 'mou_id',
        'akt_pd' => 'akt_pd_id',
        'anggota_akt_pd' => 'anggota_akt_pd_id',
        'bimbing_pd' => 'bimbing_pd_id',
        'asesor' => 'asesor_id',
        'unit_ukk' => 'unit_ukk_id',
        'tujuan_pembelajaran' => 'tp_id',
        'teknik_penilaian' => 'teknik_penilaian_id',
        'kewirausahaan' => 'kewirausahaan_id',
    ];

    /**
     * Secondary single-column unique constraints to check before inserting master rows.
     * Avoids ON CONFLICT / insertOrIgnore / upsert so PostgreSQL 9.4 stays supported.
     *
     * @var array<string, list<string>>
     */
    private const MASTER_UNIQUE_COLUMNS = [
        'users' => ['email'],
    ];

    /**
     * Root semester tables (all have direct semester_id column) in parent-first insert order.
     *
     * @var list<string>
     */
    private const ROOT_TABLES_INSERT_ORDER = [
        'rombongan_belajar',
        'rombel_4_tahun',
        'pembelajaran',
        'anggota_rombel',
        'ekstrakurikuler',
        'praktik_kerja_lapangan',
        'rencana_ukk',
        'kasek',
        'pd_keluar',
        'ptk_keluar',
        'status_penilaian',
        'settings',
    ];

    /**
     * Child transactional tables in parent-first insert order.
     * Delete order is the exact reverse of this list.
     *
     * @var list<string>
     */
    private const CHILD_TABLES_INSERT_ORDER = [
        'bobot_keterampilan',
        'rencana_penilaian',
        'tp_mapel',
        'rencana_budaya_kerja',
        'aspek_budaya_kerja',
        'rapor_pts',
        'nilai_akhir',
        'nilai_sumatif',
        'nilai_tp',
        'nilai_pts',
        'nilai_rapor',
        'nilai_remedial',
        'nilai_sikap',
        'nilai_karakter',
        'nilai_us',
        'nilai_un',
        'deskripsi_mata_pelajaran',
        'deskripsi_sikap',
        'kd_nilai',
        'tp_nilai',
        'nilai',
        'absensi',
        'catatan_wali',
        'catatan_ppk',
        'kenaikan_kelas',
        'prestasi',
        'prakerin',
        'anggota_kewirausahaan',
        'catatan_budaya_kerja',
        'nilai_budaya_kerja',
        'nilai_ekstrakurikuler',
        'pd_pkl',
        'nilai_pkl',
        'absensi_pkl',
        'tp_pkl',
        'nilai_ukk',
        'dapodik.matev_rapor',
    ];

    /**
     * @return list<array{semester_id: string, nama: string, rombel_count: int, nilai_count: int}>
     */
    public function listAvailableSemesters(ConnectionInterface $conn): array
    {
        $rombelTable = $this->resolveTable($conn, 'rombongan_belajar');
        if ($rombelTable === null) {
            return [];
        }

        $rombelCounts = $conn->table($rombelTable)
            ->selectRaw('semester_id, COUNT(*) as total')
            ->whereNotNull('semester_id')
            ->groupBy('semester_id')
            ->pluck('total', 'semester_id')
            ->all();

        $semesterNames = [];
        $refSemester = $this->resolveTable($conn, 'ref.semester') ?? $this->resolveTable($conn, 'semester');
        if ($refSemester !== null) {
            $semesterNames = $conn->table($refSemester)
                ->pluck('nama', 'semester_id')
                ->all();
        }

        $pembelajaranTable = $this->resolveTable($conn, 'pembelajaran');
        $nilaiTable = $this->resolveTable($conn, 'nilai_akhir');
        $nilaiCounts = [];
        if ($pembelajaranTable !== null && $nilaiTable !== null) {
            $nilaiCounts = $conn->table($nilaiTable . ' as n')
                ->join($pembelajaranTable . ' as p', 'p.pembelajaran_id', '=', 'n.pembelajaran_id')
                ->selectRaw('p.semester_id, COUNT(*) as total')
                ->groupBy('p.semester_id')
                ->pluck('total', 'semester_id')
                ->all();
        }

        $allIds = array_unique(array_merge(array_keys($rombelCounts), array_keys($nilaiCounts)));
        rsort($allIds, SORT_STRING);

        $result = [];
        foreach ($allIds as $id) {
            $idStr = (string) $id;
            $result[] = [
                'semester_id' => $idStr,
                'nama' => (string) ($semesterNames[$idStr] ?? $this->formatSemesterFallbackName($idStr)),
                'rombel_count' => (int) ($rombelCounts[$idStr] ?? 0),
                'nilai_count' => (int) ($nilaiCounts[$idStr] ?? 0),
            ];
        }

        return $result;
    }

    /**
     * @param  list<string>  $semesterIds
     * @return array{master: array<string, list<array<string, mixed>>>, semester: array<string, list<array<string, mixed>>>}
     */
    public function extractBundleData(ConnectionInterface $conn, array $semesterIds): array
    {
        $semesterIds = array_values(array_unique(array_filter(array_map('strval', $semesterIds))));
        if ($semesterIds === []) {
            return ['master' => [], 'semester' => []];
        }

        $semesterData = [];
        foreach (self::ROOT_TABLES_INSERT_ORDER as $table) {
            $resolved = $this->resolveTable($conn, $table);
            if ($resolved === null) {
                continue;
            }
            $query = $conn->table($resolved)->whereIn('semester_id', $semesterIds);
            $semesterData[$table] = $this->rowsToArray($query->get());
        }

        $rombelIds = $this->pluckColumn($semesterData['rombongan_belajar'] ?? [], 'rombongan_belajar_id');
        $pembelajaranIds = $this->pluckColumn($semesterData['pembelajaran'] ?? [], 'pembelajaran_id');
        $anggotaRombelIds = $this->pluckColumn($semesterData['anggota_rombel'] ?? [], 'anggota_rombel_id');
        $ekskulIds = $this->pluckColumn($semesterData['ekstrakurikuler'] ?? [], 'ekstrakurikuler_id');
        $pklIds = $this->pluckColumn($semesterData['praktik_kerja_lapangan'] ?? [], 'pkl_id');
        $rencanaUkkIds = $this->pluckColumn($semesterData['rencana_ukk'] ?? [], 'rencana_ukk_id');

        $childFilters = [
            'bobot_keterampilan' => [['pembelajaran_id', $pembelajaranIds]],
            'rencana_penilaian' => [['pembelajaran_id', $pembelajaranIds]],
            'tp_mapel' => [['pembelajaran_id', $pembelajaranIds]],
            'rencana_budaya_kerja' => [['pembelajaran_id', $pembelajaranIds], ['rombongan_belajar_id', $rombelIds]],
            'rapor_pts' => [['rombongan_belajar_id', $rombelIds], ['pembelajaran_id', $pembelajaranIds]],
            'nilai_akhir' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_sumatif' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_tp' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_pts' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_rapor' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_remedial' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_sikap' => [['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_karakter' => [['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_us' => [['rombongan_belajar_id', $rombelIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_un' => [['rombongan_belajar_id', $rombelIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'deskripsi_mata_pelajaran' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'deskripsi_sikap' => [['anggota_rombel_id', $anggotaRombelIds]],
            'kd_nilai' => [['anggota_rombel_id', $anggotaRombelIds]],
            'tp_nilai' => [['anggota_rombel_id', $anggotaRombelIds]],
            'nilai' => [['anggota_rombel_id', $anggotaRombelIds]],
            'absensi' => [['anggota_rombel_id', $anggotaRombelIds]],
            'catatan_wali' => [['anggota_rombel_id', $anggotaRombelIds]],
            'catatan_ppk' => [['anggota_rombel_id', $anggotaRombelIds]],
            'kenaikan_kelas' => [['anggota_rombel_id', $anggotaRombelIds]],
            'prestasi' => [['anggota_rombel_id', $anggotaRombelIds]],
            'prakerin' => [['anggota_rombel_id', $anggotaRombelIds]],
            'anggota_kewirausahaan' => [['anggota_rombel_id', $anggotaRombelIds]],
            'catatan_budaya_kerja' => [['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_budaya_kerja' => [['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_ekstrakurikuler' => [['anggota_rombel_id', $anggotaRombelIds], ['ekstrakurikuler_id', $ekskulIds]],
            'pd_pkl' => [['pkl_id', $pklIds]],
            'nilai_pkl' => [['pkl_id', $pklIds]],
            'absensi_pkl' => [['pkl_id', $pklIds]],
            'tp_pkl' => [['pkl_id', $pklIds]],
            'nilai_ukk' => [['rencana_ukk_id', $rencanaUkkIds]],
            'dapodik.matev_rapor' => [['pembelajaran_id', $pembelajaranIds]],
        ];

        foreach (self::CHILD_TABLES_INSERT_ORDER as $table) {
            if ($table === 'aspek_budaya_kerja') {
                $rbkIds = $this->pluckColumn($semesterData['rencana_budaya_kerja'] ?? [], 'rencana_budaya_kerja_id');
                $rows = $this->fetchWhereInAny($conn, $table, [['rencana_budaya_kerja_id', $rbkIds]]);
            } else {
                $rows = $this->fetchWhereInAny($conn, $table, $childFilters[$table] ?? []);
            }
            if ($rows !== []) {
                $semesterData[$table] = $rows;
            }
        }

        $masterData = $this->extractReferencedMaster($conn, $semesterData);

        return [
            'master' => $masterData,
            'semester' => $semesterData,
        ];
    }

    /**
     * Apply a per-semester restore atomically inside a DB transaction.
     *
     * @param  list<string>  $semesterIds
     * @param  array{master?: array<string, list<array<string, mixed>>>, semester?: array<string, list<array<string, mixed>>>}  $bundleData
     */
    public function applySemesterRestore(ConnectionInterface $targetConn, array $semesterIds, array $bundleData): void
    {
        $semesterIds = array_values(array_unique(array_filter(array_map('strval', $semesterIds))));
        if ($semesterIds === []) {
            return;
        }

        $targetConn->transaction(function () use ($targetConn, $semesterIds, $bundleData): void {
            $this->deleteTargetSemesterRows($targetConn, $semesterIds);

            $masterData = $bundleData['master'] ?? [];
            foreach (self::MASTER_TABLES as $table => $pk) {
                $rows = $masterData[$table] ?? [];
                if ($rows === []) {
                    continue;
                }
                $resolved = $this->resolveTable($targetConn, $table);
                if ($resolved === null) {
                    continue;
                }
                $uniqueCols = self::MASTER_UNIQUE_COLUMNS[$table] ?? [];
                foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
                    $ids = array_values(array_filter(array_column($chunk, $pk), static fn ($v) => $v !== null));
                    $existing = $ids !== []
                        ? array_flip(array_map('strval', $targetConn->table($resolved)->whereIn($pk, $ids)->pluck($pk)->all()))
                        : [];

                    $existingUnique = [];
                    foreach ($uniqueCols as $col) {
                        $vals = array_values(array_unique(array_filter(array_column($chunk, $col), static fn ($v) => $v !== null && $v !== '')));
                        $existingUnique[$col] = $vals !== []
                            ? array_flip(array_map('strval', $targetConn->table($resolved)->whereIn($col, $vals)->pluck($col)->all()))
                            : [];
                    }

                    $seenIds = [];
                    $seenUnique = [];
                    $toInsert = [];
                    foreach ($chunk as $row) {
                        $id = $row[$pk] ?? null;
                        if ($id !== null) {
                            $idKey = (string) $id;
                            if (isset($existing[$idKey]) || isset($seenIds[$idKey])) {
                                continue;
                            }
                        }

                        $skip = false;
                        foreach ($uniqueCols as $col) {
                            $val = $row[$col] ?? null;
                            if ($val === null || $val === '') {
                                continue;
                            }
                            $valKey = (string) $val;
                            if (isset($existingUnique[$col][$valKey]) || isset($seenUnique[$col][$valKey])) {
                                $skip = true;
                                break;
                            }
                        }
                        if ($skip) {
                            continue;
                        }

                        if ($id !== null) {
                            $seenIds[(string) $id] = true;
                        }
                        foreach ($uniqueCols as $col) {
                            $val = $row[$col] ?? null;
                            if ($val !== null && $val !== '') {
                                $seenUnique[$col][(string) $val] = true;
                            }
                        }
                        $toInsert[] = $row;
                    }

                    if ($toInsert !== []) {
                        $targetConn->table($resolved)->insert($toInsert);
                    }
                }
            }

            $semesterData = $bundleData['semester'] ?? [];
            foreach (self::ROOT_TABLES_INSERT_ORDER as $table) {
                $rows = $semesterData[$table] ?? [];
                if ($rows === []) {
                    continue;
                }
                $resolved = $this->resolveTable($targetConn, $table);
                if ($resolved === null) {
                    continue;
                }
                if ($table === 'settings') {
                    $rows = array_values(array_filter(array_map(static function (array $row): ?array {
                        if (($row['semester_id'] ?? null) === null) {
                            return null;
                        }
                        unset($row['id']);

                        return $row;
                    }, $rows)));
                }
                foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
                    $targetConn->table($resolved)->insert($chunk);
                }
            }

            foreach (self::CHILD_TABLES_INSERT_ORDER as $table) {
                $rows = $semesterData[$table] ?? [];
                if ($rows === []) {
                    continue;
                }
                $resolved = $this->resolveTable($targetConn, $table);
                if ($resolved === null) {
                    continue;
                }
                foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
                    $targetConn->table($resolved)->insert($chunk);
                }
            }
        });
    }

    /**
     * @param  list<string>  $semesterIds
     */
    private function deleteTargetSemesterRows(ConnectionInterface $conn, array $semesterIds): void
    {
        $rombelIds = $this->pluckFromTable($conn, 'rombongan_belajar', 'rombongan_belajar_id', 'semester_id', $semesterIds);
        $pembelajaranIds = $this->pluckFromTable($conn, 'pembelajaran', 'pembelajaran_id', 'semester_id', $semesterIds);
        $anggotaRombelIds = $this->pluckFromTable($conn, 'anggota_rombel', 'anggota_rombel_id', 'semester_id', $semesterIds);
        $ekskulIds = $this->pluckFromTable($conn, 'ekstrakurikuler', 'ekstrakurikuler_id', 'semester_id', $semesterIds);
        $pklIds = $this->pluckFromTable($conn, 'praktik_kerja_lapangan', 'pkl_id', 'semester_id', $semesterIds);
        $rencanaUkkIds = $this->pluckFromTable($conn, 'rencana_ukk', 'rencana_ukk_id', 'semester_id', $semesterIds);

        $rbkIds = [];
        $rbkTable = $this->resolveTable($conn, 'rencana_budaya_kerja');
        if ($rbkTable !== null && ($pembelajaranIds !== [] || $rombelIds !== [])) {
            $rbkRows = $this->fetchWhereInAny($conn, 'rencana_budaya_kerja', [
                ['pembelajaran_id', $pembelajaranIds],
                ['rombongan_belajar_id', $rombelIds],
            ]);
            $rbkIds = $this->pluckColumn($rbkRows, 'rencana_budaya_kerja_id');
        }

        $deleteFilters = [
            'dapodik.matev_rapor' => [['pembelajaran_id', $pembelajaranIds]],
            'nilai_ukk' => [['rencana_ukk_id', $rencanaUkkIds]],
            'tp_pkl' => [['pkl_id', $pklIds]],
            'absensi_pkl' => [['pkl_id', $pklIds]],
            'nilai_pkl' => [['pkl_id', $pklIds]],
            'pd_pkl' => [['pkl_id', $pklIds]],
            'nilai_ekstrakurikuler' => [['anggota_rombel_id', $anggotaRombelIds], ['ekstrakurikuler_id', $ekskulIds]],
            'nilai_budaya_kerja' => [['anggota_rombel_id', $anggotaRombelIds]],
            'catatan_budaya_kerja' => [['anggota_rombel_id', $anggotaRombelIds]],
            'anggota_kewirausahaan' => [['anggota_rombel_id', $anggotaRombelIds]],
            'prakerin' => [['anggota_rombel_id', $anggotaRombelIds]],
            'prestasi' => [['anggota_rombel_id', $anggotaRombelIds]],
            'kenaikan_kelas' => [['anggota_rombel_id', $anggotaRombelIds]],
            'catatan_ppk' => [['anggota_rombel_id', $anggotaRombelIds]],
            'catatan_wali' => [['anggota_rombel_id', $anggotaRombelIds]],
            'absensi' => [['anggota_rombel_id', $anggotaRombelIds]],
            'nilai' => [['anggota_rombel_id', $anggotaRombelIds]],
            'tp_nilai' => [['anggota_rombel_id', $anggotaRombelIds]],
            'kd_nilai' => [['anggota_rombel_id', $anggotaRombelIds]],
            'deskripsi_sikap' => [['anggota_rombel_id', $anggotaRombelIds]],
            'deskripsi_mata_pelajaran' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_un' => [['rombongan_belajar_id', $rombelIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_us' => [['rombongan_belajar_id', $rombelIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_karakter' => [['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_sikap' => [['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_remedial' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_rapor' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_pts' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_tp' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_sumatif' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'nilai_akhir' => [['pembelajaran_id', $pembelajaranIds], ['anggota_rombel_id', $anggotaRombelIds]],
            'rapor_pts' => [['rombongan_belajar_id', $rombelIds], ['pembelajaran_id', $pembelajaranIds]],
            'aspek_budaya_kerja' => [['rencana_budaya_kerja_id', $rbkIds]],
            'rencana_budaya_kerja' => [['pembelajaran_id', $pembelajaranIds], ['rombongan_belajar_id', $rombelIds]],
            'tp_mapel' => [['pembelajaran_id', $pembelajaranIds]],
            'rencana_penilaian' => [['pembelajaran_id', $pembelajaranIds]],
            'bobot_keterampilan' => [['pembelajaran_id', $pembelajaranIds]],
        ];

        foreach (array_reverse(self::CHILD_TABLES_INSERT_ORDER) as $table) {
            $resolved = $this->resolveTable($conn, $table);
            if ($resolved === null) {
                continue;
            }
            foreach ($deleteFilters[$table] ?? [] as [$col, $ids]) {
                if ($ids === [] || !$this->hasColumn($conn, $resolved, $col)) {
                    continue;
                }
                foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
                    $conn->table($resolved)->whereIn($col, $chunk)->delete();
                }
            }
        }

        foreach (array_reverse(self::ROOT_TABLES_INSERT_ORDER) as $table) {
            $resolved = $this->resolveTable($conn, $table);
            if ($resolved === null || !$this->hasColumn($conn, $resolved, 'semester_id')) {
                continue;
            }
            $conn->table($resolved)->whereIn('semester_id', $semesterIds)->delete();
        }
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $semesterData
     * @return array<string, list<array<string, mixed>>>
     */
    private function extractReferencedMaster(ConnectionInterface $conn, array $semesterData): array
    {
        $ids = [
            'sekolah' => [],
            'guru' => [],
            'peserta_didik' => [],
            'users' => [],
            'jurusan_sp' => [],
            'dudi' => [],
            'mou' => [],
            'akt_pd' => [],
            'asesor' => [],
            'unit_ukk' => [],
            'tujuan_pembelajaran' => [],
            'teknik_penilaian' => [],
            'kewirausahaan' => [],
        ];

        foreach ($semesterData as $rows) {
            foreach ($rows as $row) {
                foreach (['sekolah_id' => 'sekolah', 'peserta_didik_id' => 'peserta_didik', 'jurusan_sp_id' => 'jurusan_sp', 'dudi_id' => 'dudi', 'akt_pd_id' => 'akt_pd', 'asesor_id' => 'asesor', 'unit_ukk_id' => 'unit_ukk', 'tp_id' => 'tujuan_pembelajaran', 'teknik_penilaian_id' => 'teknik_penilaian', 'metode_id' => 'teknik_penilaian', 'kewirausahaan_id' => 'kewirausahaan', 'user_id' => 'users'] as $col => $target) {
                    if (!empty($row[$col])) {
                        $ids[$target][$row[$col]] = true;
                    }
                }
                foreach (['guru_id', 'guru_pengajar_id', 'internal', 'eksternal'] as $gCol) {
                    if (!empty($row[$gCol])) {
                        $ids['guru'][$row[$gCol]] = true;
                    }
                }
            }
        }

        $master = [];

        // Fetch primary master tables first to discover secondary FK references (e.g. akt_pd -> mou, dudi -> sekolah)
        $directMasterOrder = [
            'sekolah' => 'sekolah_id',
            'guru' => 'guru_id',
            'peserta_didik' => 'peserta_didik_id',
            'jurusan_sp' => 'jurusan_sp_id',
            'dudi' => 'dudi_id',
            'akt_pd' => 'akt_pd_id',
            'asesor' => 'asesor_id',
            'unit_ukk' => 'unit_ukk_id',
            'tujuan_pembelajaran' => 'tp_id',
            'teknik_penilaian' => 'teknik_penilaian_id',
            'kewirausahaan' => 'kewirausahaan_id',
        ];

        foreach ($directMasterOrder as $table => $pk) {
            $wanted = array_keys($ids[$table]);
            if ($wanted === []) {
                continue;
            }
            $rows = $this->fetchWhereInAny($conn, $table, [[$pk, $wanted]]);
            if ($rows !== []) {
                $master[$table] = $rows;
                foreach ($rows as $r) {
                    if (!empty($r['mou_id'])) {
                        $ids['mou'][$r['mou_id']] = true;
                    }
                    if (!empty($r['dudi_id'])) {
                        $ids['dudi'][$r['dudi_id']] = true;
                    }
                    if (!empty($r['guru_id'])) {
                        $ids['guru'][$r['guru_id']] = true;
                    }
                    if (!empty($r['user_id'])) {
                        $ids['users'][$r['user_id']] = true;
                    }
                    if (!empty($r['sekolah_id'])) {
                        $ids['sekolah'][$r['sekolah_id']] = true;
                    }
                }
            }
        }

        // Dependent master tables
        $dependentSpecs = [
            'mou' => [['mou_id', array_keys($ids['mou'])]],
            'gelar_ptk' => [['guru_id', array_keys($ids['guru'])]],
            'anggota_akt_pd' => [['akt_pd_id', array_keys($ids['akt_pd'])]],
            'bimbing_pd' => [['akt_pd_id', array_keys($ids['akt_pd'])]],
            'users' => [
                ['user_id', array_keys($ids['users'])],
                ['guru_id', array_keys($ids['guru'])],
                ['peserta_didik_id', array_keys($ids['peserta_didik'])],
            ],
        ];

        foreach ($dependentSpecs as $table => $filters) {
            $rows = $this->fetchWhereInAny($conn, $table, $filters);
            if ($rows !== []) {
                $master[$table] = $rows;
            }
        }

        // Re-order master according to MASTER_TABLES parent-first order
        $ordered = [];
        foreach (array_keys(self::MASTER_TABLES) as $table) {
            if (!empty($master[$table])) {
                $ordered[$table] = $master[$table];
            }
        }

        return $ordered;
    }

    /**
     * @param  list<array{0: string, 1: list<mixed>}>  $filters
     * @return list<array<string, mixed>>
     */
    private function fetchWhereInAny(ConnectionInterface $conn, string $table, array $filters): array
    {
        $resolved = $this->resolveTable($conn, $table);
        if ($resolved === null) {
            return [];
        }

        $collected = [];
        foreach ($filters as [$col, $ids]) {
            $ids = array_values(array_unique(array_filter($ids, static fn ($v) => $v !== null && $v !== '')));
            if ($ids === [] || !$this->hasColumn($conn, $resolved, $col)) {
                continue;
            }
            foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
                $rows = $this->rowsToArray($conn->table($resolved)->whereIn($col, $chunk)->get());
                foreach ($rows as $row) {
                    $key = json_encode($row);
                    $collected[$key] = $row;
                }
            }
        }

        return array_values($collected);
    }

    /**
     * @param  list<string>  $semesterIds
     * @return list<string>
     */
    private function pluckFromTable(ConnectionInterface $conn, string $table, string $pk, string $col, array $semesterIds): array
    {
        $resolved = $this->resolveTable($conn, $table);
        if ($resolved === null || !$this->hasColumn($conn, $resolved, $col)) {
            return [];
        }

        return array_values(array_unique(array_map('strval', $conn->table($resolved)->whereIn($col, $semesterIds)->pluck($pk)->all())));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function pluckColumn(array $rows, string $col): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!empty($row[$col])) {
                $out[(string) $row[$col]] = true;
            }
        }

        return array_keys($out);
    }

    private function resolveTable(ConnectionInterface $conn, string $table): ?string
    {
        $schema = $conn->getSchemaBuilder();
        if ($schema->hasTable($table)) {
            return $table;
        }
        if (str_contains($table, '.')) {
            [, $short] = explode('.', $table, 2);
            if ($conn->getDriverName() !== 'pgsql' && $schema->hasTable($short)) {
                return $short;
            }
        }

        return null;
    }

    private function hasColumn(ConnectionInterface $conn, string $table, string $column): bool
    {
        return $conn->getSchemaBuilder()->hasColumn($table, $column);
    }

    /**
     * @param  iterable<int, object|array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function rowsToArray(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = (array) $row;
        }

        return $out;
    }

    private function formatSemesterFallbackName(string $semesterId): string
    {
        if (preg_match('/^(\d{4})([12])$/', $semesterId, $m) === 1) {
            $year = (int) $m[1];
            $term = $m[2] === '1' ? 'Ganjil' : 'Genap';

            return sprintf('%d/%d %s', $year, $year + 1, $term);
        }

        return $semesterId;
    }
}
