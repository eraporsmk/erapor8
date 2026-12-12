# Desain Validasi & Safety Net Backup/Restore Database

**Tanggal:** 2026-12-08  
**Status:** Disetujui

## Latar Belakang Masalah
Pada alur Restore Database eRapor SMK:
1. `SettingController@upload_restore()` hanya memvalidasi `mimes:zip` tanpa memeriksa isi arsip `.zip`. User dapat meng-upload arsip `.zip` yang bukan hasil dump `spatie/laravel-backup` (misalnya arsip folder `database/` mentah PostgreSQL).
2. `App\Console\Commands\Restore` (`php artisan app:restore`) langsung memanggil `backup:restore` dengan `--reset => true`, yang menghapus tabel database (`db:wipe`) terlebih dahulu sebelum/tanpa memvalidasi apakah berkas `.zip` berisi `db-dumps/*.sql` yang valid. Akibatnya, database menjadi kosong (`relation "sessions" does not exist` / `relation "settings" does not exist`) ketika isi `.zip` tidak sesuai.

## Tujuan & Kriteria Keberhasilan
- Menolak berkas `.zip` yang tidak berisi dump `.sql` valid (`db-dumps/*.sql` berukuran > 0 byte) langsung saat upload di UI maupun sebelum `app:restore` berjalan.
- Menyediakan *safety net* backup sementara sebelum `--reset` dijalankan di `app:restore`, yang otomatis dibersihkan jika restore sukses agar tidak memakan ruang disk permanen.

## Arsitektur Solusi

### 1. Helper Validasi Arsip Backup
Memvalidasi file `.zip` menggunakan `ZipArchive` (ekstensi PHP standar):
- Memastikan file `.zip` dapat dibuka (`$zip->open($path) === true`).
- Mencari minimal 1 entry di dalam folder `db-dumps/` yang berakhiran `.sql` dan memiliki `size > 0` (`$stat['size'] > 0`).
- Menutup `ZipArchive` dengan bersih dan mengembalikan status valid beserta pesan error spesifik jika gagal.

### 2. Validasi Upload di Backend & UI (`SettingController@upload_restore` & `backup-restore.vue`)
- Di `SettingController::upload_restore()`:
  - Setelah validasi `required|mimes:zip`, jalankan pengecekan isi `.zip` pada file temporary (`request()->zip_file->getRealPath()`) sebelum `->store(...)`.
  - Jika tidak valid, lempar `ValidationException` pada field `zip_file` (HTTP 422) dengan pesan yang menjelaskan bahwa berkas harus berasal dari hasil Backup eRapor SMK (berisi `db-dumps/*.sql`).
- Di `resources/js/pages/pengaturan/backup-restore.vue`:
  - Tangkap error validasi `422` dari `$api('/setting/upload-restore', ...)` dan tampilkan pada `errors.zip_file` di `VFileInput` (serta bersihkan error saat upload baru dimulai).

### 3. Pre-Check & Safety Net di `app/Console/Commands/Restore.php`
- **Pre-Check:**
  - Cari berkas `.zip` terbaru di direktori backup (`storage_path('app/private/' . $folder)`).
  - Jika tidak ada berkas `.zip` atau validasi `ZipArchive` gagal, tampilkan pesan error dan hentikan command (`Command::FAILURE`) **sebelum** menyentuh database.
- **Safety Net Backup Sementara:**
  - Sebelum memanggil `backup:restore --reset`, buat snapshot database saat ini menggunakan `backup:run --only-db --disable-notifications` dengan nama berkas sementara khusus (misal `safety-pre-restore.zip` di folder terpisah atau prefix khusus agar tidak terpilih sebagai `latest` saat restore maupun mengacaukan daftar backup utama).
- **Eksekusi & Cleanup:**
  - Jalankan `backup:restore` dengan `--backup` mengarah ke berkas target yang sudah tervalidasi, lalu `app:update`.
  - Jika `backup:restore` mengembalikan exit code `0` (sukses), hapus berkas safety-net sementara agar tidak memakan ruang disk.
  - Jika `backup:restore` gagal, pertahankan berkas safety-net dan cetak lokasi berkas tersebut di console sebagai panduan pemulihan.
