# Design: Login Guru & Pengguna Menggunakan Akun `belajar.id` (Google OAuth2)

**Date:** 2026-12-08  
**Status:** Approved  
**Target Repo:** `dataweb` (e-Rapor SMK — Laravel 11 + Vue 3 SPA + Sanctum)

---

## 1. Latar Belakang & Tujuan

Saat ini e-Rapor SMK hanya mendukung login menggunakan `email`/`username` dan `password` lokal e-Rapor (`POST /api/auth/login`). Banyak sekolah pengguna *fork* e-Rapor menginginkan opsi login alternatif menggunakan akun **belajar.id** (berbasis Google Workspace for Education) sebagai pelengkap login standar.

Karena OAuth `belajar.id` pada aplikasi synchronizer/Dapodik terikat pada Client ID dan Redirect URI server pusat Kemendikbud, aplikasi e-Rapor sekolah perlu menggunakan integrasi **Direct Google OAuth2 per sekolah** yang bersifat **opsional dan dapat dikonfigurasi** (mendukung domain publik HTTPS maupun `localhost`, serta tetap aman saat fitur belum diaktifkan).

---

## 2. Arsitektur & Alur Autentikasi

Aplikasi frontend merupakan Vue 3 SPA yang menggunakan Laravel Sanctum Bearer Token (`useCookie('accessToken')`) dan membutuhkan `semester_id` saat login.

### 2.1. Alur Login via `belajar.id`
1. **Inisialisasi Halaman Login (`resources/js/pages/login.vue`):**
   - `GET /api/auth/semester` mengembalikan field tambahan `googleOAuthEnabled` (`boolean`).
   - Nilai `googleOAuthEnabled` bernilai `true` hanya jika setting `google_oauth_enabled` aktif **dan** `google_client_id` serta `google_client_secret` terisi (baik dari database `settings` maupun fallback `.env`).
   - Jika `true`, tombol **"Login dengan akun belajar.id"** ditampilkan di bawah form login reguler.
2. **Redirect ke Google:**
   - User memilih semester di dropdown, lalu menekan tombol **"Login dengan akun belajar.id"**.
   - Browser diarahkan ke `GET /auth/google/redirect?semester_id={semester_id}` (didaftarkan di `routes/web.php` **di atas** catch-all SPA route `{any?}`).
   - `SocialAuthController::redirect()` menyimpan `semester_id` dan `mode=login` ke session, mengonfigurasi driver `google` secara dinamis dari `get_setting()`/`.env`, lalu me-redirect ke Google OAuth consent screen.
3. **Callback & Validasi:**
   - Google mengarahkan kembali ke `GET /auth/google/callback`.
   - `SocialAuthController::callback()` mengambil profil user Google (`id`, `email`).
   - **Validasi Domain:** Jika `google_belajar_only` aktif (default `true`), sistem memverifikasi bahwa domain email Google berakhiran `.belajar.id` (misal `@guru.smk.belajar.id`, `@admin.smk.belajar.id`, `@belajar.id`).
   - **Pencocokan User:** Sistem mencari record pada tabel `users` secara berurutan:
     1. `where('google_id', $googleUser->getId())`
     2. `whereRaw('LOWER(email_belajar) = ?', [strtolower($googleEmail)])`
     3. `whereRaw('LOWER(email) = ?', [strtolower($googleEmail)])`
   - **Auto-Link `google_id`:** Jika user ditemukan via `email` atau `email_belajar` dan `google_id` masih kosong, `google_id` otomatis diisi.
   - **Penolakan:** Tidak ada *auto-register*. Jika user tidak ditemukan atau melanggar aturan domain, redirect ke `/login?oauth_error={pesan}`.
4. **One-Time Code Exchange (Sanctum Bridge):**
   - Jika valid, backend membuat random string `oauth_code` (64 karakter) dan menyimpannya di `Cache` (`oauth_exchange:{code}`) selama **60 detik** berisi `['user_id' => $user->user_id, 'semester_id' => $semesterId]`.
   - Backend me-redirect browser ke `/login?oauth_code={code}`.
   - `login.vue` mendeteksi query `oauth_code`, langsung memanggil `POST /api/auth/google/exchange` dengan `{ code }`, menghapus cache secara atomik (`Cache::pull`), lalu memanggil `AuthController::loggedUser($user)`.
   - Response JSON (`accessToken`, `userData`, `sekolah`, `semester`, `userAbility`, `roles`) **100% identik** dengan login reguler, dan Sanctum token tidak pernah terekspos di URL/browser history.

---

## 3. Skema Database & Account Linking

### 3.1. Migrasi Tabel `users`
Menambahkan 2 kolom nullable & unique pada tabel `users`:
- `google_id` (`string`, `nullable`, `unique`)
- `email_belajar` (`string`, `nullable`, `unique`)

### 3.2. Mekanisme Linking
1. **Otomatis:** Jika `users.email` (hasil sinkron Dapodik) sudah menggunakan akun `belajar.id`, login pertama langsung mencocokkan dan menyimpan `google_id`.
2. **Mandiri oleh Guru (Halaman Profil):**
   - Guru yang login dengan password standar e-Rapor dapat menekan **"Tautkan Akun belajar.id"** di halaman profil.
   - Mengarah ke `/auth/google/redirect?mode=link&token={short_lived_link_token}` -> setelah callback sukses, `google_id` dan `email_belajar` disimpan ke akun guru tersebut.
   - Tersedia tombol **"Putuskan Tautan"** (`DELETE /api/auth/google/unlink`) untuk menghapus `google_id` dan `email_belajar`.
3. **Admin Sekolah:**
   - Admin dapat mengisi atau memperbarui kolom `email_belajar` pada data pengguna/PTK apabila email Dapodik guru berbeda dengan email `belajar.id`-nya.

---

## 4. Konfigurasi & Keamanan

### 4.1. Pengaturan Multi-Sekolah (`settings` + fallback `.env`)
Disimpan via helper `get_setting()` dengan fallback ke `config/services.php` / `.env`:
- `google_oauth_enabled` (`boolean`, default `false`)
- `google_client_id` (`string`, nullable)
- `google_client_secret` (`string`, nullable, terenkripsi saat disimpan)
- `google_belajar_only` (`boolean`, default `true`)

### 4.2. Catatan Keamanan & Kompatibilitas
- **Default Aman, Opsi Fleksibel:** `google_belajar_only = true` mencegah login via `@gmail.com` pribadi secara default, namun Admin dapat menonaktifkannya jika sekolah ingin mengizinkan email Google lain yang sudah terdaftar di `users`.
- **Tidak Ada Registrasi Otomatis:** Akun Google yang tidak tertaut ke record `users` selalu ditolak.
- **Panduan Redirect URI di UI Admin:** Halaman Pengaturan Admin menampilkan URL Callback siap salin (`{APP_URL}/auth/google/callback`) dan peringatan otomatis jika `APP_URL` terdeteksi menggunakan IP LAN privat (karena Google OAuth hanya menerima domain publik atau `localhost`).

---

## 5. Rencana Pengujian
- **PHPUnit Feature Tests (`tests/Feature/SocialAuthTest.php`):**
  - Mocking `Laravel\Socialite\Facades\Socialite`.
  - Login sukses saat email Google cocok dengan `users.email` atau `users.email_belajar` (dan mengisi `google_id`).
  - Login ditolak saat domain bukan `*.belajar.id` ketika `google_belajar_only = true`.
  - Login diterima untuk `@gmail.com` yang terdaftar ketika `google_belajar_only = false`.
  - Login ditolak saat email Google tidak terdaftar di `users`.
  - `POST /api/auth/google/exchange` mengembalikan payload login lengkap dan menolak penggunaan ulang `oauth_code` yang sama.
