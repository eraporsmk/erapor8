# Design: Integrasi Upstream `eraporsmk/erapor8` (`origin/main`) ke Branch Custom

**Tanggal:** 2026-12-10  
**Target Repo:** `c:\eRaporSMK\dataweb`  
**Baseline Branch:** `feat/leger-nilai-akhir` (di atas `merge-base` `8db9f69`)  
**Upstream Target:** `origin/main` (`8d012d2`, 30 commit baru)

---

## 1. Tujuan & Prinsip
Menggabungkan seluruh 30 commit terbaru dari `https://github.com/eraporsmk/erapor8.git` (`origin/main`) ke branch pengembangan custom kita **tanpa menghilangkan** satu pun fitur custom yang sudah dibangun:
- **Bulk Rapor** (filter lintas rombel/jurusan/siswa + `GenerateBulkRaporJob` + unduh PDF/ZIP)
- **Leger Nilai Akhir Kelas 12** (`LegerAkhirService`, `LeggerAkhirExport`, UI monitoring/walas)
- **OAuth `belajar.id`** (`SocialAuthController`, pengaturan Google OAuth di `umum.vue`, `email_belajar` di `pengguna.vue`, login selector)
- **Tracking Password Default (`is_default_password`)** & optimasi unduh pengguna
- **Validasi Backup/Restore (`BackupArchiveService`)** & pre-restore safety net
- **Perbaikan PKL multi-pembimbing (`guru_pengajar_id`), auto-heal Sumatif, & sinkronisasi (`functions.php`, `SinkronisasiController.php`)**

Sekaligus mengadopsi seluruh perbaikan dan fitur baru upstream:
- Transkrip Nilai Admin (`TranskripController`, kop dinas/sekolah, migrasi `transkrip_nilai_manual`)
- Login NISN/NUPTK (tanpa kolom `username`)
- `CetakRaporTabel` (komponen bersama + tombol Unduh ZIP per kelas) & Admin "Cetak Rapor Kelas"
- `PasswordBawaan` service, tombol Password Default PTK, & fitur "Masuk sebagai" guru
- `DumpPostgres` (backup DB tanpa `pg_dump`), `FotoSiswa` (upload ZIP pas foto), & `hapus_rombel_ganda()`

---

## 2. Langkah Persiapan & Keamanan
1. Bersihkan file `.bak_*` untracked di `dataweb/`.
2. Commit 5 file yang sudah terverifikasi (`app/Helpers/functions.php`, `app/Http/Controllers/PklController.php`, `app/Http/Controllers/SettingController.php`, `app/Http/Controllers/SinkronisasiController.php`, `tests/Feature/PklPembimbingFilterTest.php`) ke `feat/leger-nilai-akhir` dan push ke `fork_pribadi`.
3. Buat branch integrasi baru dari `feat/leger-nilai-akhir`: `chore/merge-upstream-main`.
4. Jalankan `git fetch origin && git merge origin/main`.

---

## 3. Strategi Resolusi Konflik per Area

### A. Cetak Rapor & Monitoring
- **`walas/cetak-rapor.vue` & `monitoring/cetak-rapor.vue`**: Gunakan `<CetakRaporTabel>` dari upstream untuk tabel siswa + ZIP per kelas, sambil mempertahankan tombol/dialog **Bulk Rapor** custom kita di header/card.
- **`WalasController.php`**: Pertahankan `'nama_rombel' => $rombel?->nama` dari upstream bersama method/response custom kita.
- **`MonitoringController.php`**: Pertahankan `get_rombel()` upstream (`tingkat` opsional) + `get_legger_akhir()` & bulk kita.
- **`CetakController.php`**: Pertahankan guard `?? abort(response(..., 404))` upstream di `rapor_cover`, `rapor_pelengkap`, `rapor_pkl`, `rapor_akademik` bersama method custom kita.

### B. Pengguna, Auth, OAuth, & Backup
- **`SettingController.php` & `pengaturan/pengguna.vue`**:
  - Gabungkan `PasswordBawaan` (`passwordBawaan` flag, `password_ptk()`, `login_sebagai()`) dengan tracking `is_default_password`, edit `email_belajar`, `hasMapelPkl()`, dan `BackupArchiveService` pada `upload_restore()`.
  - Pastikan `proses_backup()` / `DumpPostgres` upstream tetap menghasilkan arsip ZIP yang lolos validasi `BackupArchiveService`.
- **`AuthController.php` & `resources/js/pages/login.vue`**:
  - Ambil perbaikan login NISN/NUPTK, `public function loggedUser($user)`, dan `localStorage.removeItem('adminAsal')` dari upstream, sambil mempertahankan tombol dan handler OAuth `belajar.id`.
- **`resources/js/pages/pengaturan/umum.vue`**:
  - Gabungkan `logo_dinas` & `kop_gambar` (Transkrip Nilai upstream) dengan pengaturan Google OAuth kita.

### C. Sinkronisasi, Referensi, & Routing
- **`app/Helpers/functions.php`**: Gabungkan `hapus_rombel_ganda()` dan perbaikan sinkronisasi upstream dengan guard/helper custom kita. Jika ada perubahan di `functions.php`, sinkronkan juga ke `c:\synchronizer\patch_erapor\functions.php` dan rebuild `patch_erapor.zip` sesuai rule `erapor-patch-release`.
- **`app/Http/Controllers/ReferensiController.php`**: Gabungkan perubahan upstream dan custom kita.
- **`routes/api.php` & `routes/web.php`**: Gabungkan seluruh route upstream (`transkrip`, `pd/foto-*`, `login-sebagai`, `password-ptk`, `rombel/hapus`) dan route custom kita (`social-auth`, `bulk-rapor`, `legger-akhir`).

### D. Aset Frontend
- **`public/build/*`**: Jangan merge manual. Setelah seluruh konflik `.vue`/`.js` selesai, jalankan `npm run build` untuk menghasilkan bundle baru yang bersih.

---

## 4. Kriteria Keberhasilan & Verifikasi
1. `git merge origin/main` selesai tanpa konflik tersisa.
2. `php -l` bersih pada semua file PHP yang disentuh.
3. `npm run build` sukses tanpa error.
4. `php artisan migrate --force` sukses (termasuk migrasi `transkrip_nilai_manual`).
5. Seluruh PHPUnit test suite (`php artisan test`) lulus (`PASS`).
6. Jika `functions.php` berubah, `c:\synchronizer\patch_erapor\functions.php` disinkronkan dan `test_silent_failure_and_wilayah_mitigation.ps1` lulus.
