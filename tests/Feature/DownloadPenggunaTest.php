<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Rap2hpoutre\FastExcel\FastExcel;
use Tests\TestCase;

class DownloadPenggunaTest extends TestCase
{
    use DatabaseTransactions;

    private function createPtkUser(Sekolah $sekolah, Semester $semester, array $attributes = []): User
    {
        $suffix = Str::lower(Str::random(8));
        $defaultPassword = $attributes['default_password'] ?? 'pass1234';

        $user = User::create(array_merge([
            'name' => 'PTK Test ' . $suffix,
            'email' => 'ptk_' . $suffix . '@example.test',
            'password' => Hash::make($defaultPassword),
            'default_password' => $defaultPassword,
            'sekolah_id' => $sekolah->sekolah_id,
            'last_sync' => now(),
            'last_login_at' => null,
        ], $attributes));

        $guruRole = Role::where('name', 'guru')->firstOrFail();
        $user->addRole($guruRole, $semester->nama);

        return $user;
    }

    public function test_ensure_default_password_column_self_heals(): void
    {
        User::ensureDefaultPasswordColumn();

        $this->assertTrue(Schema::hasColumn('users', 'is_default_password'));
    }

    public function test_download_pengguna_uses_flag_without_re_hashing_and_backfills_legacy_null(): void
    {
        User::ensureDefaultPasswordColumn();

        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->firstOrFail();

        // 1. Flag true: trusts flag without running Hash::check (even if hash differs in test)
        $flaggedTrueUser = $this->createPtkUser($sekolah, $semester, [
            'name' => 'AAA Flagged True',
            'default_password' => 'deftrue1',
            'password' => Hash::make('other-hash'),
            'is_default_password' => true,
        ]);

        // 2. Flag false: must export null password even though default_password is set
        $flaggedFalseUser = $this->createPtkUser($sekolah, $semester, [
            'name' => 'AAA Flagged False',
            'default_password' => 'deffalse',
            'password' => Hash::make('deffalse'),
            'is_default_password' => false,
        ]);

        // 3. Legacy null with matching password: runs Hash::check once and backfills flag to true
        $legacyMatchUser = $this->createPtkUser($sekolah, $semester, [
            'name' => 'AAA Legacy Match',
            'default_password' => 'legacym1',
            'password' => Hash::make('legacym1'),
            'is_default_password' => null,
        ]);

        // 4. Legacy null with custom password: runs Hash::check once and backfills flag to false
        $legacyCustomUser = $this->createPtkUser($sekolah, $semester, [
            'name' => 'AAA Legacy Custom',
            'default_password' => 'legacyc1',
            'password' => Hash::make('custom-secret'),
            'is_default_password' => null,
        ]);

        $response = $this->get("/downloads/pengguna/ptk/{$sekolah->sekolah_id}/{$semester->semester_id}");
        $response->assertStatus(200);

        $tempFile = tempnam(sys_get_temp_dir(), 'pengguna_test_') . '.xlsx';
        file_put_contents($tempFile, $response->streamedContent());

        try {
            $rows = (new FastExcel)->import($tempFile)->keyBy('email');
        } finally {
            @unlink($tempFile);
        }

        $this->assertSame('deftrue1', $rows[$flaggedTrueUser->email]['password'] ?? null);
        $this->assertSame('', (string) ($rows[$flaggedFalseUser->email]['password'] ?? ''));
        $this->assertSame('legacym1', $rows[$legacyMatchUser->email]['password'] ?? null);
        $this->assertSame('', (string) ($rows[$legacyCustomUser->email]['password'] ?? ''));

        $this->assertTrue((bool) $legacyMatchUser->fresh()->is_default_password);
        $this->assertFalse((bool) $legacyCustomUser->fresh()->is_default_password);
    }

    public function test_reset_password_marks_is_default_password_true(): void
    {
        User::ensureDefaultPasswordColumn();

        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->firstOrFail();
        $admin = User::where('sekolah_id', $sekolah->sekolah_id)->firstOrFail();
        $target = $this->createPtkUser($sekolah, $semester, [
            'is_default_password' => false,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/setting/update-user', [
            'aksi' => 'reset-password',
            'user_id' => $target->user_id,
        ]);

        $response->assertStatus(200);
        $this->assertTrue((bool) $target->fresh()->is_default_password);
    }

    public function test_update_profile_password_marks_is_default_password_false(): void
    {
        User::ensureDefaultPasswordColumn();

        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->firstOrFail();
        $target = $this->createPtkUser($sekolah, $semester, [
            'is_default_password' => true,
        ]);

        $response = $this->actingAs($target)->postJson('/api/auth/user', [
            'user_id' => $target->user_id,
            'name' => $target->name,
            'email' => $target->email,
            'password' => 'new-custom-pass',
            'password_confirmation' => 'new-custom-pass',
        ]);

        $response->assertStatus(200);
        $this->assertFalse((bool) $target->fresh()->is_default_password);
    }
}
