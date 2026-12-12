# Merge Upstream `eraporsmk/erapor8` (`origin/main`) Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Menggabungkan seluruh 30 commit terbaru dari `origin/main` (`8d012d2`) ke branch custom kita di `c:\eRaporSMK\dataweb` tanpa menghilangkan satu pun fitur custom (Bulk Rapor, Leger Nilai Akhir, OAuth `belajar.id`, `is_default_password`, `BackupArchiveService`, PKL multi-pembimbing, dan patch sinkronisasi).

**Architecture:** Commit terlebih dahulu perubahan yang sudah terverifikasi di working tree `feat/leger-nilai-akhir`, buat branch integrasi `chore/merge-upstream-main`, lakukan `git merge origin/main`, selesaikan konflik secara terstruktur per domain fitur (Cetak Rapor, Auth/Pengguna/Setting, Sinkronisasi/Routing), lalu rebuild aset (`npm run build`), migrasikan database, jalankan seluruh test suite PHPUnit, dan sinkronkan `c:\synchronizer\patch_erapor` jika `functions.php` berubah.

**Tech Stack:** Git, PHP 8.x / Laravel 11, Vue 3 / Vuetify / Vite, PHPUnit, PowerShell.

---

### Task 1: Amankan Baseline `feat/leger-nilai-akhir`

**Files:**
- Commit: `app/Helpers/functions.php`, `app/Http/Controllers/PklController.php`, `app/Http/Controllers/SettingController.php`, `app/Http/Controllers/SinkronisasiController.php`, `tests/Feature/PklPembimbingFilterTest.php`
- Remove untracked `.bak_*`: `app/Helpers/functions.php.bak_20261210`, `app/Http/Controllers/PklController.php.bak_20261210`, `app/Http/Controllers/SinkronisasiController.php.bak_20261209`, `app/Http/Controllers/SinkronisasiController.php.bak_20261210`

**Step 1: Hapus file `.bak_*` untracked dan verifikasi `git status`**
Run in `c:\eRaporSMK\dataweb`:
```powershell
Remove-Item -Force app/Helpers/functions.php.bak_20261210, app/Http/Controllers/PklController.php.bak_20261210, app/Http/Controllers/SinkronisasiController.php.bak_20261209, app/Http/Controllers/SinkronisasiController.php.bak_20261210
git status --short
```
Expected: hanya 5 file `M` yang tersisa.

**Step 2: Commit dan push baseline ke `fork_pribadi`**
```powershell
git add app/Helpers/functions.php app/Http/Controllers/PklController.php app/Http/Controllers/SettingController.php app/Http/Controllers/SinkronisasiController.php tests/Feature/PklPembimbingFilterTest.php
git commit -m "fix(sync,pkl,users): finalize sync payload guards, pkl guru_pengajar filter, and default password guard"
git push fork_pribadi feat/leger-nilai-akhir
```
Expected: working tree clean (`nothing to commit, working tree clean`).

---

### Task 2: Buat Branch Integrasi & Mulai `git merge origin/main`

**Files:**
- Branch: `chore/merge-upstream-main`

**Step 1: Buat branch dan jalankan merge**
```powershell
git checkout -b chore/merge-upstream-main
git fetch origin
git merge origin/main --no-commit --no-ff
```
Expected: Git melaporkan daftar file konflik (sekitar 14 file sumber + `public/build/*`).

**Step 2: Reset konflik `public/build/*` sementara**
Jangan merge manual file hash di `public/build/*`; pilih salah satu sisi dulu (`git checkout --theirs -- public/build`) dan tandai akan di-rebuild di Task 7.

---

### Task 3: Resolve Konflik Cetak Rapor & Monitoring

**Files:**
- Modify: `resources/js/pages/walas/cetak-rapor.vue`
- Modify: `resources/js/pages/monitoring/cetak-rapor.vue`
- Modify: `app/Http/Controllers/WalasController.php`
- Modify: `app/Http/Controllers/MonitoringController.php`
- Modify: `app/Http/Controllers/CetakController.php`

**Step 1: Gabungkan `walas/cetak-rapor.vue` dan `monitoring/cetak-rapor.vue`**
- Gunakan komponen `<CetakRaporTabel>` dari upstream untuk merender tabel siswa + tombol "Unduh semua" ZIP per kelas (`namaRombel`).
- Pertahankan tombol/card/dialog **Bulk Rapor** custom kita (filter tingkat, rombel, mix jurusan, siswa spesifik, trigger `GenerateBulkRaporJob`, polling status, dan download ZIP/PDF).

**Step 2: Gabungkan Controller terkait**
- `WalasController.php`: pertahankan `'nama_rombel' => $rombel?->nama` dari upstream serta method custom kita.
- `MonitoringController.php`: pertahankan `get_rombel()` upstream (`->when(request()->tingkat, ...)`) dan method `get_legger_akhir()` serta endpoint bulk kita.
- `CetakController.php`: pertahankan guard `?? abort(response('Siswa tidak ditemukan ...', 404))` dari upstream di `rapor_cover`, `rapor_pelengkap`, `rapor_pkl`, `rapor_akademik` bersama seluruh method custom kita.

**Step 3: Lint PHP controllers**
```powershell
php -l app/Http/Controllers/WalasController.php
php -l app/Http/Controllers/MonitoringController.php
php -l app/Http/Controllers/CetakController.php
```
Expected: `No syntax errors detected`.

---

### Task 4: Resolve Konflik Auth, Pengguna, OAuth, & Backup

**Files:**
- Modify: `app/Http/Controllers/AuthController.php`
- Modify: `resources/js/pages/login.vue`
- Modify: `app/Http/Controllers/SettingController.php`
- Modify: `resources/js/pages/pengaturan/pengguna.vue`
- Modify: `resources/js/pages/pengaturan/umum.vue`

**Step 1: Gabungkan `AuthController.php` dan `login.vue`**
- `AuthController.php`: gunakan validasi NISN/NUPTK upstream (tanpa `username`), pertahankan `public function loggedUser($user)` dan semua penyesuaian custom kita.
- `login.vue`: gabungkan `localStorage.removeItem('adminAsal')` dari upstream dengan tombol/handler OAuth `belajar.id` dan multi-account selector kita.

**Step 2: Gabungkan `SettingController.php`, `pengaturan/pengguna.vue`, dan `pengaturan/umum.vue`**
- `SettingController.php`:
  - Pertahankan `PasswordBawaan`, `login_sebagai()`, `password_ptk()`, `logo_dinas`, `kop_gambar`, dan `DumpPostgres` / `check_update()` dari upstream.
  - Pertahankan `is_default_password` (`ensureDefaultPasswordColumnIfAvailable()`), `email_belajar` pada `update_user()`, `hasMapelPkl()` pada `generate_ptk()`, Google OAuth settings pada `index()`/`update()`, serta `BackupArchiveService` pada `upload_restore()`.
  - Verifikasi `proses_backup()` (`DumpPostgres`) menghasilkan format ZIP yang kompatibel dengan `BackupArchiveService`.
- `pengaturan/pengguna.vue`:
  - Gabungkan tombol **Password Default PTK** dan **Masuk sebagai** + `passwordBawaan` flag dari upstream dengan kolom/dialog edit `email_belajar` dan `is_default_password` kita.
- `pengaturan/umum.vue`:
  - Gabungkan section **Kop Transkrip Nilai** (`logo_dinas`, `kop_gambar`) dari upstream dengan section pengaturan **Google / belajar.id OAuth** kita.

**Step 3: Lint PHP controllers**
```powershell
php -l app/Http/Controllers/AuthController.php
php -l app/Http/Controllers/SettingController.php
```
Expected: `No syntax errors detected`.

---

### Task 5: Resolve Konflik Sinkronisasi, Referensi, & Routing

**Files:**
- Modify: `app/Helpers/functions.php`
- Modify: `app/Http/Controllers/ReferensiController.php`
- Modify: `routes/api.php`
- Modify: `routes/web.php`

**Step 1: Gabungkan `app/Helpers/functions.php` dan `ReferensiController.php`**
- Di `functions.php`: pertahankan `hapus_rombel_ganda()` dan perbaikan sinkronisasi upstream (`insert_rombel`, `simpan_pd`, `simpan_ekskul`, `filter_agama_siswa`, `keterangan_ukk`) sambil mempertahankan seluruh guard/helper custom kita (`safe_json_encode`, `simpan_pembelajaran` guard, dll.).
- Di `ReferensiController.php`: gabungkan perubahan upstream dan custom kita.

**Step 2: Gabungkan `routes/api.php` dan `routes/web.php`**
- Pastikan seluruh route upstream (`transkrip/*`, `pd/foto-*`, `rombel/hapus`, `login-sebagai`, `password-ptk`) dan seluruh route custom kita (`auth/google/*`, `bulk-rapor/*`, `legger-akhir/*`, `restore/upload`) terdaftar tanpa duplikasi.

**Step 3: Lint PHP**
```powershell
php -l app/Helpers/functions.php
php -l app/Http/Controllers/ReferensiController.php
php -l routes/api.php
php -l routes/web.php
```
Expected: `No syntax errors detected`.

---

### Task 6: Sinkronisasi `c:\synchronizer\patch_erapor` (Jika `functions.php` Berubah)

**Files:**
- Modify (if needed): `c:\synchronizer\patch_erapor\functions.php`
- Rebuild (if needed): `c:\synchronizer\patch_erapor.zip`

**Step 1: Bandingkan dan sinkronkan `functions.php`**
Jika `app/Helpers/functions.php` berubah saat merge, salin ke `c:\synchronizer\patch_erapor\functions.php`, lint dengan `c:\synchronizer\php\php.exe -l`, jalankan `c:\synchronizer\test_silent_failure_and_wilayah_mitigation.ps1`, update `c:\synchronizer\CHANGELOG.md`, dan rebuild `c:\synchronizer\patch_erapor.zip` menggunakan `tar -a -c -f` (sesuai `@erapor-patch-release`).

---

### Task 7: Rebuild Assets, Migrasi, & Verifikasi Akhir

**Step 1: Autoload, Build Frontend, & Migrasi**
```powershell
composer dump-autoload
npm run build
php artisan migrate --force
```
Expected: build sukses tanpa error, tabel `transkrip_nilai_manual` termigrasi.

**Step 2: Jalankan Seluruh Test Suite PHPUnit**
```powershell
php artisan test
```
Expected: semua test PASS.

**Step 3: Commit Hasil Merge**
```powershell
git add -A
git commit -m "chore: merge upstream eraporsmk/erapor8 main (8d012d2) preserving custom features"
```
