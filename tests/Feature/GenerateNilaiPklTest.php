<?php

namespace Tests\Feature;

use App\Models\Pembelajaran;
use App\Models\User;
use Tests\TestCase;

class GenerateNilaiPklTest extends TestCase
{
    public function test_generate_nilai_pkl_without_nilai_pkl_returns_warning_instead_of_500(): void
    {
        $user = User::first();
        $this->assertNotNull($user, 'Harus ada user di database untuk pengujian');

        // Cari pembelajaran PKL (800001000) yang punya pd_pkl tetapi belum ada nilai_pkl
        $pembelajaran = Pembelajaran::where('mata_pelajaran_id', '800001000')
            ->whereHas('pd_pkl', function ($query) {
                $query->whereDoesntHave('nilai_pkl');
            })
            ->whereDoesntHave('pd_pkl', function ($query) {
                $query->whereHas('nilai_pkl');
            })
            ->first();

        $this->assertNotNull($pembelajaran, 'Harus ada pembelajaran PKL tanpa nilai_pkl untuk pengujian');

        $response = $this->actingAs($user)->postJson('/api/dashboard/generate-nilai', [
            'pembelajaran_id' => $pembelajaran->pembelajaran_id,
            'mata_pelajaran_id' => $pembelajaran->mata_pelajaran_id,
            'rombongan_belajar_id' => $pembelajaran->rombongan_belajar_id,
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['color', 'title', 'text'])
            ->assertJson([
                'color' => 'warning',
            ]);
        $this->assertNotEmpty($response->json('text'));
    }

    public function test_generate_nilai_with_unknown_pembelajaran_returns_404_json(): void
    {
        $user = User::first();
        $this->assertNotNull($user);

        $response = $this->actingAs($user)->postJson('/api/dashboard/generate-nilai', [
            'pembelajaran_id' => '00000000-0000-0000-0000-000000000000',
            'mata_pelajaran_id' => '800001000',
            'rombongan_belajar_id' => '00000000-0000-0000-0000-000000000000',
        ]);

        $response->assertStatus(404)
            ->assertJsonStructure(['color', 'title', 'text'])
            ->assertJson([
                'color' => 'error',
            ]);
    }
}
