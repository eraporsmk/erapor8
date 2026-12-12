<?php

namespace Tests\Feature;

use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class SocialAuthTest extends TestCase
{
    use DatabaseTransactions;

    private function enableGoogleOAuth(bool $belajarOnly = true): void
    {
        Setting::updateOrCreate(
            ['key' => 'google_oauth_enabled'],
            ['value' => '1']
        );
        Setting::updateOrCreate(
            ['key' => 'google_client_id'],
            ['value' => 'test-client-id.apps.googleusercontent.com']
        );
        Setting::updateOrCreate(
            ['key' => 'google_client_secret'],
            ['value' => Crypt::encryptString('test-client-secret')]
        );
        Setting::updateOrCreate(
            ['key' => 'google_belajar_only'],
            ['value' => $belajarOnly ? '1' : '0']
        );
    }

    private function mockSocialiteUser(string $id, string $email, string $name = 'Guru Test'): void
    {
        $abstractUser = Mockery::mock(SocialiteUser::class);
        $abstractUser->shouldReceive('getId')->andReturn($id);
        $abstractUser->shouldReceive('getEmail')->andReturn($email);
        $abstractUser->shouldReceive('getName')->andReturn($name);
        $abstractUser->shouldReceive('getAvatar')->andReturn(null);

        $provider = Mockery::mock('Laravel\Socialite\Contracts\Provider');
        $provider->shouldReceive('user')->andReturn($abstractUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_semester_endpoint_returns_google_oauth_status(): void
    {
        $this->enableGoogleOAuth();

        $response = $this->getJson('/api/auth/semester');

        $response->assertStatus(200);
        $response->assertJsonPath('googleOAuthEnabled', true);
    }

    public function test_google_callback_rejects_non_belajar_domain_when_strict_mode_enabled(): void
    {
        $this->enableGoogleOAuth(belajarOnly: true);
        $sekolah = Sekolah::first();
        $semester = Semester::where('periode_aktif', 1)->first();

        User::create([
            'name' => 'Guru Gmail',
            'email' => 'guru.test@gmail.com',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);

        $this->mockSocialiteUser('google-sub-123', 'guru.test@gmail.com');

        $response = $this->withSession(['oauth_semester_id' => $semester->semester_id])
            ->get('/auth/google/callback');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringContainsString('/login?oauth_error=', $location);
    }

    public function test_google_callback_allows_registered_gmail_when_strict_mode_disabled(): void
    {
        $this->enableGoogleOAuth(belajarOnly: false);
        $sekolah = Sekolah::first();
        $semester = Semester::where('periode_aktif', 1)->first();

        $user = User::create([
            'name' => 'Guru Gmail Allowed',
            'email' => 'guru.allowed@gmail.com',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);

        $this->mockSocialiteUser('google-sub-456', 'guru.allowed@gmail.com');

        $response = $this->withSession(['oauth_semester_id' => $semester->semester_id])
            ->get('/auth/google/callback');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringContainsString('/login?oauth_code=', $location);
        $this->assertEquals('google-sub-456', $user->fresh()->google_id);
    }

    public function test_google_callback_rejects_unregistered_email(): void
    {
        $this->enableGoogleOAuth(belajarOnly: true);
        $semester = Semester::where('periode_aktif', 1)->first();

        $this->mockSocialiteUser('google-sub-999', 'stranger@guru.smk.belajar.id');

        $response = $this->withSession(['oauth_semester_id' => $semester->semester_id])
            ->get('/auth/google/callback');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringContainsString('/login?oauth_error=', $location);
    }

    public function test_google_callback_matches_email_belajar_and_issues_one_time_code(): void
    {
        $this->enableGoogleOAuth(belajarOnly: true);
        $sekolah = Sekolah::first();
        $semester = Semester::where('periode_aktif', 1)->first();

        $user = User::create([
            'name' => 'Guru Belajar',
            'email' => 'dapodik.guru@gmail.com',
            'email_belajar' => 'guru.smk@guru.smk.belajar.id',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);

        $this->mockSocialiteUser('google-sub-789', 'guru.smk@guru.smk.belajar.id');

        $response = $this->withSession(['oauth_semester_id' => $semester->semester_id])
            ->get('/auth/google/callback');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringContainsString('/login?oauth_code=', $location);

        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('oauth_code', $query);
        $cached = Cache::get('oauth_exchange:' . $query['oauth_code']);
        $this->assertNotNull($cached);
        $this->assertEquals($user->user_id, $cached['user_id']);
        $this->assertEquals('google-sub-789', $user->fresh()->google_id);
    }

    public function test_exchange_endpoint_returns_sanctum_login_payload_and_invalidates_code(): void
    {
        $sekolah = Sekolah::first();
        $semester = Semester::where('periode_aktif', 1)->first();

        $user = User::create([
            'name' => 'Guru Exchange',
            'email' => 'exchange@guru.smk.belajar.id',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);

        $code = Str::random(64);
        Cache::put("oauth_exchange:{$code}", [
            'user_id' => $user->user_id,
            'semester_id' => $semester->semester_id,
        ], now()->addSeconds(60));

        $first = $this->postJson('/api/auth/google/exchange', ['code' => $code]);
        $first->assertStatus(200);
        $first->assertJsonStructure([
            'accessToken',
            'userData',
            'sekolah',
            'semester',
            'userAbility',
            'roles',
        ]);

        // Second attempt with the same one-time code must fail
        $second = $this->postJson('/api/auth/google/exchange', ['code' => $code]);
        $second->assertStatus(422);
    }

    public function test_google_callback_logs_error_and_redirects_with_oauth_error_when_socialite_throws(): void
    {
        $this->enableGoogleOAuth(belajarOnly: true);

        $provider = Mockery::mock('Laravel\Socialite\Contracts\Provider');
        $provider->shouldReceive('user')->andThrow(new \RuntimeException('cURL error 60: SSL certificate problem'));

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringContainsString('/login?oauth_error=', $location);
    }

    public function test_admin_can_update_user_email_belajar_via_setting_endpoint(): void
    {
        $sekolah = Sekolah::first();
        $admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin.test@smk.sch.id',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);
        $guru = User::create([
            'name' => 'Guru Target',
            'email' => 'guru.target@gmail.com',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);

        $response = $this->actingAs($admin)->postJson('/api/setting/update-user', [
            'aksi' => 'update-email-belajar',
            'user_id' => $guru->user_id,
            'email_belajar' => 'Guru.Target@guru.smk.belajar.id',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('color', 'success');
        $this->assertEquals('guru.target@guru.smk.belajar.id', $guru->fresh()->email_belajar);
    }

    public function test_admin_can_assign_same_email_belajar_to_multiple_users(): void
    {
        $sekolah = Sekolah::first();
        $admin = User::create([
            'name' => 'Admin Multi',
            'email' => 'admin.multi@smk.sch.id',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);
        $guru = User::create([
            'name' => 'Guru Multi',
            'email' => 'guru.multi@msn.com',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);

        $sharedEmail = 'dwi.multi@admin.smk.belajar.id';

        $res1 = $this->actingAs($admin)->postJson('/api/setting/update-user', [
            'aksi' => 'update-email-belajar',
            'user_id' => $admin->user_id,
            'email_belajar' => $sharedEmail,
        ]);
        $res2 = $this->actingAs($admin)->postJson('/api/setting/update-user', [
            'aksi' => 'update-email-belajar',
            'user_id' => $guru->user_id,
            'email_belajar' => $sharedEmail,
        ]);

        $res1->assertStatus(200);
        $res2->assertStatus(200);
        $this->assertEquals($sharedEmail, $admin->fresh()->email_belajar);
        $this->assertEquals($sharedEmail, $guru->fresh()->email_belajar);
    }

    public function test_google_callback_redirects_to_account_selector_when_multiple_users_match(): void
    {
        $this->enableGoogleOAuth(belajarOnly: true);
        $sekolah = Sekolah::first();
        $semester = Semester::where('periode_aktif', 1)->first();

        $userA = User::create([
            'name' => 'Akun Admin',
            'email' => 'admin.a@smk.sch.id',
            'email_belajar' => 'shared@guru.smk.belajar.id',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);
        $userB = User::create([
            'name' => 'Akun Guru',
            'email' => 'guru.b@msn.com',
            'email_belajar' => 'shared@guru.smk.belajar.id',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);

        $this->mockSocialiteUser('google-sub-shared', 'shared@guru.smk.belajar.id');

        $response = $this->withSession(['oauth_semester_id' => $semester->semester_id])
            ->get('/auth/google/callback');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringContainsString('/login?oauth_select=', $location);

        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $cached = Cache::get('oauth_select:' . $query['oauth_select']);
        $this->assertNotNull($cached);
        $this->assertEqualsCanonicalizing([$userA->user_id, $userB->user_id], $cached['user_ids']);
        $this->assertEquals('google-sub-shared', $userA->fresh()->google_id);
        $this->assertEquals('google-sub-shared', $userB->fresh()->google_id);
    }

    public function test_google_accounts_and_select_endpoints_enforce_candidate_list(): void
    {
        $sekolah = Sekolah::first();
        $semester = Semester::where('periode_aktif', 1)->first();

        $userA = User::create([
            'name' => 'Kandidat A',
            'email' => 'kandidat.a@smk.sch.id',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);
        $userB = User::create([
            'name' => 'Kandidat B',
            'email' => 'kandidat.b@msn.com',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);
        $outsider = User::create([
            'name' => 'Orang Luar',
            'email' => 'outsider@smk.sch.id',
            'password' => Hash::make('secret123'),
            'sekolah_id' => $sekolah?->sekolah_id,
            'last_sync' => now(),
        ]);

        $token = Str::random(64);
        Cache::put("oauth_select:{$token}", [
            'user_ids' => [$userA->user_id, $userB->user_id],
            'semester_id' => $semester->semester_id,
        ], now()->addSeconds(120));

        $listRes = $this->postJson('/api/auth/google/accounts', ['token' => $token]);
        $listRes->assertStatus(200);
        $listRes->assertJsonCount(2, 'accounts');

        // Reject user_id outside candidate list (IDOR protection)
        $badSelect = $this->postJson('/api/auth/google/select', [
            'token' => $token,
            'user_id' => $outsider->user_id,
        ]);
        $badSelect->assertStatus(422);

        // Allow valid candidate
        $goodSelect = $this->postJson('/api/auth/google/select', [
            'token' => $token,
            'user_id' => $userB->user_id,
        ]);
        $goodSelect->assertStatus(200);
        $goodSelect->assertJsonPath('userData.user_id', $userB->user_id);

        // Token must be single-use once selected
        $reuse = $this->postJson('/api/auth/google/select', [
            'token' => $token,
            'user_id' => $userA->user_id,
        ]);
        $reuse->assertStatus(422);
    }

    public function test_profile_page_embeds_belajar_id_linking_inside_main_card_and_constrains_photo_height(): void
    {
        $content = file_get_contents(resource_path('js/pages/profile.vue'));
        $this->assertNotFalse($content);

        // Tautan Akun belajar.id must be integrated inside the single main VCard, not a second card below the fold
        $this->assertSame(1, substr_count($content, '<VCard '), 'profile.vue should use a single VCard so belajar.id linking stays above the fold');
        $this->assertStringContainsString('Tautan Akun belajar.id', $content);

        // Empty VCardText spacer should be removed
        $this->assertStringNotContainsString('<VCardText></VCardText>', $content);

        // Profile photo VImg must constrain height/max-height so tall portrait photos do not push content down
        $this->assertMatchesRegularExpression('/<VImg\b[^>]*\b(?:max-height|height)=["\']?\d+/', $content);
    }
}
