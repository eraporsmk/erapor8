# PKL TP Mapping & Rombel Resolution Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Fix PKL rombel listing and TP mapping so PKL supervisors see all assigned rombels (across `guru_id`, `guru_pengajar_id` with nullable `kelompok_id`/`no_urut`, and `bimbing_pd` PKS/Prakerin assignments) in both `Referensi > Tujuan Pembelajaran` and `PKL > Perencanaan`.

**Architecture:** Fix ungrouped `orWhere` precedence in `ReferensiController::kondisiPembelajaran()`, `ReferensiController::save_tp()`, and `PklController::get_rombel()`. Relax `kelompok_id`/`no_urut` non-null requirements for PKL (`800001000`), include `bimbing_pd` (`anggota_rombel -> anggota_akt_pd -> akt_pd -> bimbing_pd`) rombel resolution for PKL TP mapping and `PklController::get_rombel()`, and extend `PklController::resolvePklGuruIds()` so TPs mapped via `bimbing_pd` rombels are visible in `PklController::get_tp()`.

**Tech Stack:** Laravel (PHP), Eloquent ORM, PHPUnit (`php artisan test`)

**Design Doc:** `docs/plans/2026-12-08-pkl-tp-mapping-rombel-design.md`

---

### Task 1: Fix `ReferensiController::kondisiPembelajaran()` and `get_data()` for PKL Rombel Mapping

**Files:**
- Modify: `c:\eRaporSMK\dataweb\app\Http\Controllers\ReferensiController.php:145-244`
- Modify: `c:\eRaporSMK\dataweb\app\Http\Controllers\ReferensiController.php:355-362`
- Test: `c:\eRaporSMK\dataweb\tests\Feature\PklPembimbingFilterTest.php`

**Step 1: Write the failing test in `tests/Feature/PklPembimbingFilterTest.php`**

Add a test verifying that a PKL supervisor assigned to 2 rombels (e.g., one via `guru_id` and one via `guru_pengajar_id` with `kelompok_id = null` and `no_urut = null`, plus a case where a teacher is only assigned via `bimbing_pd` on another rombel) receives all expected rombels from `POST /referensi/get-data` (`data=rombel`, `mapping=1`).

**Step 2: Run test to verify it fails**

Run: `cd c:\eRaporSMK\dataweb; php artisan test --filter PklPembimbingFilterTest`
Expected: FAIL on the new TP mapping rombel assertions (only 1 rombel returned or 0 rombels returned for `bimbing_pd`-only supervisor).

**Step 3: Implement grouped `orWhere`, PKL `kelompok_id`/`no_urut` relaxation, and `bimbing_pd` rombel lookup in `ReferensiController.php`**

In `ReferensiController::kondisiPembelajaran($mata_pelajaran_id = NULL)`:
```php
    private function kondisiPembelajaran($mata_pelajaran_id = NULL){
        return function($query) use ($mata_pelajaran_id){
            $query->where('sekolah_id', request()->sekolah_id);
            $query->where('semester_id', request()->semester_id);
            if($mata_pelajaran_id){
                $query->where('mata_pelajaran_id', $mata_pelajaran_id);
            }
            if(request()->pembelajaran_id){
                $query->where('pembelajaran.pembelajaran_id', request()->pembelajaran_id);
            }
            if(request()->rombongan_belajar_id){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            }
            $query->where(function($q){
                $q->where('guru_id', request()->guru_id)
                  ->orWhere('guru_pengajar_id', request()->guru_id);
            });
            if((string) $mata_pelajaran_id !== '800001000'){
                $query->where(function($q){
                    $q->where(function($q2){
                        $q2->whereNotNull('kelompok_id')
                           ->whereNotNull('no_urut');
                    });
                    if(hasRole('pembimbing', request()->periode_aktif)){
                        $q->orWhere('mata_pelajaran_id', '800001000');
                    }
                });
            }
            $filterKurikulumByRombel = hasRole('pembimbing', request()->periode_aktif)
                ? true
                : !request()->rombongan_belajar_id;
            if(request()->add_kd && $filterKurikulumByRombel){
                $query->whereHas('rombongan_belajar', function($query){
                    $query->whereHas('kurikulum', function($query){
                        $query->where('nama_kurikulum', 'ILIKE', '%REV%');
                    });
                });
            }
            if(request()->add_cp && $filterKurikulumByRombel){
                $query->whereHas('rombongan_belajar', function($query){
                    $query->whereHas('kurikulum', function($query){
                        $query->where('nama_kurikulum', 'ILIKE', '%Merdeka%');
                    });
                });
            }
        };
    }
```

In `ReferensiController::get_data()` (`request()->data == 'rombel'` around lines 355-362):
```php
                    if(request()->add_kd || request()->add_cp || request()->mapping){
                        if(request()->mapping && (string) $mata_pelajaran_id === '800001000'){
                            $query->where(function($q) use ($mata_pelajaran_id){
                                $q->whereHas('pembelajaran', $this->kondisiPembelajaran($mata_pelajaran_id));
                                $q->orWhere(function($q2) use ($mata_pelajaran_id){
                                    $q2->whereHas('pembelajaran', function($q3) use ($mata_pelajaran_id){
                                        $q3->where('sekolah_id', request()->sekolah_id);
                                        $q3->where('semester_id', request()->semester_id);
                                        $q3->where('mata_pelajaran_id', $mata_pelajaran_id);
                                    });
                                    $q2->whereHas('anggota_rombel.anggota_akt_pd.akt_pd.bimbing_pd', function($q3){
                                        $q3->where('guru_id', request()->guru_id);
                                    });
                                });
                            });
                        } else {
                            $query->whereHas('pembelajaran', $this->kondisiPembelajaran($mata_pelajaran_id));
                        }
                    } elseif(request()->nilai){
```

**Step 4: Run test to verify Task 1 passes**

Run: `cd c:\eRaporSMK\dataweb; php artisan test --filter PklPembimbingFilterTest`
Expected: PASS

---

### Task 2: Fix `ReferensiController::save_tp()` Grouping & `bimbing_pd` Fallback

**Files:**
- Modify: `c:\eRaporSMK\dataweb\app\Http\Controllers\ReferensiController.php:1012-1053`
- Test: `c:\eRaporSMK\dataweb\tests\Feature\PklPembimbingFilterTest.php`

**Step 1: Write the failing test in `tests/Feature/PklPembimbingFilterTest.php`**

Add assertions calling `POST /referensi/tujuan-pembelajaran/save` (`aksi: 'mapping'`) for:
- A supervisor with 2 PKL rombels (`guru_id` + `guru_pengajar_id`).
- A supervisor linked only via `bimbing_pd` on a target rombel.
Verify `tp_mapel` records are created for all selected rombels' `800001000` `pembelajaran` rows.

**Step 2: Run test to verify it fails**

Run: `cd c:\eRaporSMK\dataweb; php artisan test --filter PklPembimbingFilterTest`
Expected: FAIL because `save_tp()` finds 0 `pembelajaran` rows for the `bimbing_pd`-only rombel and has ungrouped `orWhere`.

**Step 3: Update `ReferensiController::save_tp()`**

In `ReferensiController.php:1014-1053`:
```php
                foreach(request()->rombongan_belajar_id as $rombongan_belajar_id){
                    $pembelajaran = Pembelajaran::where('semester_id', request()->semester_id)
                        ->where('sekolah_id', request()->sekolah_id)
                        ->where('mata_pelajaran_id', $mata_pelajaran_id)
                        ->where('rombongan_belajar_id', $rombongan_belajar_id)
                        ->where(function($query){
                            $query->where('guru_id', request()->guru_id)
                                  ->orWhere('guru_pengajar_id', request()->guru_id);
                        })->get();

                    if($pembelajaran->isEmpty() && (string) $mata_pelajaran_id === '800001000'){
                        $isPembimbingBimbingPd = RombonganBelajar::where('rombongan_belajar_id', $rombongan_belajar_id)
                            ->whereHas('anggota_rombel.anggota_akt_pd.akt_pd.bimbing_pd', function($q){
                                $q->where('guru_id', request()->guru_id);
                            })->exists();
                        if($isPembimbingBimbingPd){
                            $pembelajaran = Pembelajaran::where('semester_id', request()->semester_id)
                                ->where('sekolah_id', request()->sekolah_id)
                                ->where('mata_pelajaran_id', $mata_pelajaran_id)
                                ->where('rombongan_belajar_id', $rombongan_belajar_id)
                                ->get();
                        }
                    }

                    if($pembelajaran->count()){
                        foreach($pembelajaran as $mapel){
                            $pembelajaran_id[] = $mapel->pembelajaran_id;
                            TpMapel::updateOrCreate([
                                'tp_id' => request()->tp_id,
                                'pembelajaran_id' => $mapel->pembelajaran_id,
                            ]);
                            $insert++;
                        }
                    }
                }
            } else {
                $insert = TpMapel::whereHas('pembelajaran', function($query) use ($mata_pelajaran_id){
                    $query->where('semester_id', request()->semester_id)
                        ->where('sekolah_id', request()->sekolah_id)
                        ->where('mata_pelajaran_id', $mata_pelajaran_id)
                        ->where(function($q){
                            $q->where('guru_id', request()->guru_id)
                              ->orWhere('guru_pengajar_id', request()->guru_id);
                        });
                })->where('tp_id', request()->tp_id)->delete();
            }
```

**Step 4: Run test to verify Task 2 passes**

Run: `cd c:\eRaporSMK\dataweb; php artisan test --filter PklPembimbingFilterTest`
Expected: PASS

---

### Task 3: Align `PklController::get_rombel()` and `resolvePklGuruIds()` with `bimbing_pd`

**Files:**
- Modify: `c:\eRaporSMK\dataweb\app\Http\Controllers\PklController.php:22-37`
- Modify: `c:\eRaporSMK\dataweb\app\Http\Controllers\PklController.php:163-178`
- Test: `c:\eRaporSMK\dataweb\tests\Feature\PklPembimbingFilterTest.php`

**Step 1: Write the failing test in `tests/Feature/PklPembimbingFilterTest.php`**

Add assertions verifying:
- `PklController` `get-data` (`data=rombel`) returns rombels where the teacher is either `guru_id`/`guru_pengajar_id` on `800001000` OR assigned via `bimbing_pd`, while respecting `tingkat`, `semester_id`, and `sekolah_id`.
- `PklController` `get-data` (`data=tp`) returns TPs mapped onto that rombel's `800001000` `pembelajaran` for the `bimbing_pd` supervisor.

**Step 2: Run test to verify it fails**

Run: `cd c:\eRaporSMK\dataweb; php artisan test --filter PklPembimbingFilterTest`
Expected: FAIL on `bimbing_pd` rombel/TP assertions in `PklController`.

**Step 3: Update `PklController::resolvePklGuruIds()` and `PklController::get_rombel()`**

In `PklController::resolvePklGuruIds()`:
```php
    private function resolvePklGuruIds($guruId, $semesterId = null, $rombonganBelajarId = null): array
    {
        $dapodikGuruIds = Pembelajaran::where('mata_pelajaran_id', 800001000)
            ->when($semesterId, function ($query) use ($semesterId) {
                $query->where('semester_id', $semesterId);
            })
            ->when($rombonganBelajarId, function ($query) use ($rombonganBelajarId) {
                $query->where('rombongan_belajar_id', $rombonganBelajarId);
            })
            ->where(function ($query) use ($guruId) {
                $query->where('guru_pengajar_id', $guruId)
                    ->orWhereHas('rombongan_belajar.anggota_rombel.anggota_akt_pd.akt_pd.bimbing_pd', function ($q) use ($guruId) {
                        $q->where('guru_id', $guruId);
                    });
            })
            ->pluck('guru_id')
            ->filter()
            ->all();

        return array_values(array_unique(array_merge([$guruId], $dapodikGuruIds)));
    }
```

In `PklController::get_rombel()`:
```php
    private function get_rombel(){
        $data = RombonganBelajar::where(function($query){
            if(request()->tingkat){
                $query->where('tingkat', request()->tingkat);
            }
            if(request()->semester_id){
                $query->where('semester_id', request()->semester_id);
            }
            if(request()->sekolah_id){
                $query->where('sekolah_id', request()->sekolah_id);
            }
            $query->where(function($q){
                $q->whereHas('pembelajaran', function($q2){
                    $q2->where('mata_pelajaran_id', 800001000);
                    $q2->where('semester_id', request()->semester_id);
                    $q2->where(function($q3){
                        $q3->where('guru_id', request()->guru_id)
                           ->orWhere('guru_pengajar_id', request()->guru_id);
                    });
                })->orWhere(function($q2){
                    $q2->whereHas('pembelajaran', function($q3){
                        $q3->where('mata_pelajaran_id', 800001000);
                        $q3->where('semester_id', request()->semester_id);
                    });
                    $q2->whereHas('anggota_rombel.anggota_akt_pd.akt_pd.bimbing_pd', function($q3){
                        $q3->where('guru_id', request()->guru_id);
                    });
                });
            });
        })->orderBy('nama')->get();
        return $data;
    }
```

**Step 4: Run test suite to verify everything passes**

Run: `cd c:\eRaporSMK\dataweb; php artisan test --filter PklPembimbingFilterTest`
Expected: PASS (all existing + new test cases pass).

**Step 5: Commit**

```bash
git add app/Http/Controllers/ReferensiController.php app/Http/Controllers/PklController.php tests/Feature/PklPembimbingFilterTest.php
git commit -m "fix(pkl): include all pembimbing rombels in TP mapping and PKL planning"
```

---

Plan complete and saved to `docs/plans/2026-12-08-pkl-tp-mapping-rombel.md`. Two execution options:

1. **Subagent-Driven (this session)** - Dispatch fresh subagent per task, review between tasks, fast iteration.
2. **Parallel Session (separate)** - Open new session with `executing-plans`, batch execution with checkpoints.
