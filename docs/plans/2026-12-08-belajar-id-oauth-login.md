# Login `belajar.id` (Google OAuth2) Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Menambahkan opsi login alternatif menggunakan akun Google / `belajar.id` di e-Rapor SMK melalui `laravel/socialite`, lengkap dengan pengaturan multi-sekolah di Admin UI, *account linking* (otomatis & manual), dan bridge ke Laravel Sanctum SPA.

**Architecture:** Menggunakan `laravel/socialite` dengan konfigurasi dinamis per sekolah (`get_setting()` dengan fallback `.env`). Alur OAuth berjalan melalui web routes (`/auth/google/redirect` & `/auth/google/callback`) yang menghasilkan *one-time exchange code* di Cache (60 detik), lalu ditukar oleh Vue SPA (`login.vue`) via `POST /api/auth/google/exchange` untuk menghasilkan payload `AuthController::loggedUser()` yang identik dengan login reguler.

**Tech Stack:** Laravel 11, Laravel Socialite, Laravel Sanctum, PostgreSQL, Vue 3 (Vuetify), PHPUnit.

---

### Task 1: Install `laravel/socialite` & Config `services.php`

**Files:**
- Modify: `composer.json` (via `composer require`)
- Modify: `config/services.php:17-38`
- Modify: `.env.example`

**Step 1: Install `laravel/socialite`**

Run:
```powershell
composer require laravel/socialite
```
Expected: Package `laravel/socialite` installed and `composer.json` / `composer.lock` updated.

**Step 2: Add `google` config to `config/services.php`**

```php
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],
```

**Step 3: Commit**

```powershell
git add composer.json composer.lock config/services.php
git commit -m "chore: install laravel/socialite and configure google service"
```

---

### Task 2: Database Migration (`google_id` & `email_belajar` on `users`)

**Files:**
- Create: `database/migrations/2026_12_08_000001_add_google_oauth_columns_to_users_table.php`
- Test: `tests/Feature/SocialAuthTest.php`

**Step 1: Create migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id')->nullable()->unique()->after('email');
            $table->string('email_belajar')->nullable()->unique()->after('google_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropUnique(['email_belajar']);
            $table->dropColumn(['google_id', 'email_belajar']);
        });
    }
};
```

**Step 2: Run migration**

Run:
```powershell
php artisan migrate
```
Expected: `2026_12_08_000001_add_google_oauth_columns_to_users_table ... DONE`.

**Step 3: Commit**

```powershell
git add database/migrations/2026_12_08_000001_add_google_oauth_columns_to_users_table.php
git commit -m "feat(db): add google_id and email_belajar columns to users table"
```

---

### Task 3: Backend `SocialAuthController` & Routes (TDD)

**Files:**
- Create: `tests/Feature/SocialAuthTest.php`
- Create: `app/Http/Controllers/SocialAuthController.php`
- Modify: `app/Http/Controllers/AuthController.php:25-42,127` (expose `googleOAuthEnabled` in `semester()`, change `loggedUser()` to `public`)
- Modify: `routes/web.php:38-43` (register `/auth/google/redirect` and `/auth/google/callback` above `{any?}`)
- Modify: `routes/api.php:20-32` (add `POST /auth/google/exchange`, `POST /auth/google/link-token`, `DELETE /auth/google/unlink`)

**Step 1: Write failing tests in `tests/Feature/SocialAuthTest.php`**

Test cases to include:
1. `test_semester_endpoint_returns_google_oauth_status()`
2. `test_google_callback_rejects_non_belajar_domain_when_strict_mode_enabled()`
3. `test_google_callback_allows_registered_gmail_when_strict_mode_disabled()`
4. `test_google_callback_rejects_unregistered_email()`
5. `test_google_callback_matches_email_or_email_belajar_and_issues_one_time_code()`
6. `test_exchange_endpoint_returns_sanctum_login_payload_and_invalidates_code()`

**Step 2: Run test to verify it fails**

Run:
```powershell
php artisan test tests/Feature/SocialAuthTest.php
```
Expected: FAIL (`SocialAuthController` / routes not defined).

**Step 3: Implement `SocialAuthController.php` & update `AuthController.php`, `routes/web.php`, `routes/api.php`**

Key implementation details:
- Helper `configureGoogleDriver()` membaca `get_setting('google_client_id') ?: config('services.google.client_id')` dan `get_setting('google_client_secret')` (decrypted jika tersimpan terenkripsi, fallback `config('services.google.client_secret')`), serta `url('/auth/google/callback')` untuk `redirect`, lalu `config(['services.google' => ...])`.
- `redirect(Request $request)`:
  - Simpan `oauth_semester_id` ke session (default semester aktif jika kosong).
  - Jika ada `link_token` valid di Cache (`oauth_link:{token}`), simpan `oauth_link_user_id` di session.
  - Return `Socialite::driver('google')->redirect()`.
- `callback(Request $request)`:
  - Ambil `$googleUser = Socialite::driver('google')->user()`.
  - Jika `oauth_link_user_id` ada di session:
    - Cek domain jika `google_belajar_only` aktif.
    - Pastikan `google_id` & `email_belajar` belum dipakai user lain.
    - Update `google_id` & `email_belajar` pada user tersebut, redirect ke `/profile?oauth_linked=1`.
  - Mode login:
    - Cek `google_belajar_only` (default `true`): tolak jika `!Str::endsWith(strtolower($email), '.belajar.id') && strtolower($email) !== 'belajar.id'`.
    - Cari user via `google_id`, lalu `LOWER(email_belajar)`, lalu `LOWER(email)`.
    - Jika tidak ditemukan: redirect `/login?oauth_error=...`.
    - Jika `google_id` kosong: update `$user->google_id = $googleUser->getId()`.
    - Simpan one-time code (`Str::random(64)`) ke `Cache::put("oauth_exchange:{$code}", ['user_id' => $user->user_id, 'semester_id' => $semesterId], now()->addSeconds(60))`.
    - Redirect ke `/login?oauth_code={$code}`.
- `exchange(Request $request)`:
  - Validasi `code` required.
  - `$payload = Cache::pull("oauth_exchange:{$request->code}")`.
  - Jika null: return 422.
  - Ambil `$user = User::findOrFail($payload['user_id'])`.
  - Merge `semester_id` ke `$request` dan return `response()->json(app(AuthController::class)->loggedUser($user))`.

**Step 4: Run tests to verify they pass**

Run:
```powershell
php artisan test tests/Feature/SocialAuthTest.php
```
Expected: PASS (all 6 tests passing).

**Step 5: Commit**

```powershell
git add app/Http/Controllers/SocialAuthController.php app/Http/Controllers/AuthController.php routes/web.php routes/api.php tests/Feature/SocialAuthTest.php
git commit -m "feat(auth): implement Google/belajar.id OAuth2 login and one-time exchange"
```

---

### Task 4: Admin Settings & User `email_belajar` Management

**Files:**
- Modify: `app/Http/Controllers/SettingController.php` (`index()` & `update()` untuk `google_oauth_enabled`, `google_client_id`, `google_client_secret`, `google_belajar_only`, `google_redirect_uri`, serta `update_user()` untuk `email_belajar`)
- Modify: `resources/js/pages/pengaturan/umum.vue` (atau file halaman pengaturan umum yang ada — cek exact path sebelum edit)
- Modify: `resources/js/pages/profile.vue` (atau halaman profil user — tombol "Tautkan Akun belajar.id" & "Putuskan Tautan")

**Step 1: Add settings read/save & encryption for `google_client_secret` in `SettingController.php`**
**Step 2: Add UI card "Login Google / belajar.id" in Admin Settings Vue page (with copyable Callback URI & LAN IP warning)**
**Step 3: Add "Tautkan Akun belajar.id" / "Putuskan Tautan" in Profile Vue page**
**Step 4: Commit**

```powershell
git add app/Http/Controllers/SettingController.php resources/js/
git commit -m "feat(settings): add Google/belajar.id OAuth configuration and profile linking UI"
```

---

### Task 5: Frontend `login.vue` Integration & Build

**Files:**
- Modify: `resources/js/pages/login.vue:40-195`

**Step 1: Update `login.vue`**
- Tambahkan state `googleOAuthEnabled = ref(false)` dari `/auth/semester`.
- Tambahkan tombol **"Login dengan akun belajar.id"** di bawah tombol Login reguler (`v-if="googleOAuthEnabled"`), yang mengarahkan `window.location.href = '/auth/google/redirect?semester_id=' + encodeURIComponent(form.value.semester_id)`.
- Di `onMounted`:
  - Jika `route.query.oauth_error` ada, tampilkan `toast.error(...)` dan bersihkan query URL.
  - Jika `route.query.oauth_code` ada, panggil `$api('/auth/google/exchange', { method: 'POST', body: { code: route.query.oauth_code } })`, simpan cookie (`accessToken`, `userData`, `userAbilityRules`, `sekolah`, `semester`, `roles`, `profilePhotoPath`) dan redirect persis seperti `login()`.

**Step 2: Build frontend assets & run full test suite**

Run:
```powershell
npm run build
php artisan test tests/Feature/SocialAuthTest.php
```
Expected: Vite build succeeds without errors and PHPUnit tests pass.

**Step 3: Commit**

```powershell
git add resources/js/pages/login.vue public/build/
git commit -m "feat(ui): add belajar.id OAuth button and exchange handler on login page"
```
