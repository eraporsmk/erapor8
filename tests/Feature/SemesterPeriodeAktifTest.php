<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\TahunAjaran;
use App\Models\Semester;
use App\Models\User;
use App\Models\Sekolah;
use Illuminate\Support\Facades\Artisan;

class SemesterPeriodeAktifTest extends TestCase
{
    public function test_update_smt_does_not_deactivate_historical_active_academic_years(): void
    {
        // Pastikan tahun ajaran 2023 aktif sebelum command dijalankan
        TahunAjaran::where('tahun_ajaran_id', '2023')->update(['periode_aktif' => 1]);

        // Jalankan artisan app:update-smt
        Artisan::call('app:update-smt');

        // Pastikan tahun ajaran 2023 tetap aktif (tidak di-set ke 0 oleh $year - 3)
        $tahun2023 = TahunAjaran::find('2023');
        $this->assertEquals('1', (string) $tahun2023->periode_aktif, 'Tahun ajaran 2023 harus tetap aktif (periode_aktif = 1) setelah update-smt');
    }

    public function test_update_smt_auto_heals_deactivated_historical_years(): void
    {
        // Simulasikan database sekolah lain yang sudah terlanjur dinonaktifkan (periode_aktif = 0)
        TahunAjaran::where('tahun_ajaran_id', '2023')->update(['periode_aktif' => 0]);

        // Jalankan artisan app:update-smt
        Artisan::call('app:update-smt');

        // Pastikan command secara otomatis memulihkan status aktif tahun ajaran 2023
        $tahun2023 = TahunAjaran::find('2023');
        $this->assertEquals('1', (string) $tahun2023->periode_aktif, 'Tahun ajaran 2023 harus otomatis pulih (periode_aktif = 1) setelah update-smt dijalankan');
    }

    public function test_auth_semester_dropdown_contains_historical_semesters(): void
    {
        TahunAjaran::where('tahun_ajaran_id', '2023')->update(['periode_aktif' => 1]);

        $response = $this->getJson('/api/auth/semester');

        $response->assertStatus(200);

        $semesters = collect($response->json('semester'));
        $semesterIds = $semesters->pluck('semester_id')->map(fn($id) => (string)$id)->all();

        $this->assertContains('20231', $semesterIds, 'Dropdown login harus memuat semester 20231 (2023/2024 Ganjil)');
        $this->assertContains('20232', $semesterIds, 'Dropdown login harus memuat semester 20232 (2023/2024 Genap)');
    }

    public function test_pengaturan_umum_semester_dropdown_only_contains_recent_semesters(): void
    {
        TahunAjaran::where('tahun_ajaran_id', '2023')->update(['periode_aktif' => 1]);
        $sekolah = Sekolah::first();
        $user = User::first();

        $response = $this->actingAs($user)->getJson('/api/setting?sekolah_id=' . $sekolah->sekolah_id . '&semester_id=' . semester_id());

        $response->assertStatus(200);

        $semesters = collect($response->json('semester'));
        $semesterIds = $semesters->pluck('semester_id')->map(fn($id) => (string)$id)->all();

        // Di Pengaturan Umum, dropdown hanya untuk periode aktif berjalan (maksimal 4 semester terbaru)
        // dan tidak boleh menawarkan semester 3 tahun lalu (20231 / 20232)
        $this->assertLessThanOrEqual(4, count($semesterIds), 'Dropdown Pengaturan Umum maksimal menampilkan 4 semester terbaru');
        $this->assertNotContains('20231', $semesterIds, 'Dropdown Pengaturan Umum tidak boleh memuat semester lampau 20231');
    }
}
