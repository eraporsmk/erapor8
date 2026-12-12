<?php

namespace Tests\Unit;

use Mpdf\Mpdf;
use Tests\TestCase;

class IdentitasPesertaDidikTtdSpacerTest extends TestCase
{
    private function extractSignatureBranches(): array
    {
        $blade = file_get_contents(resource_path('views/cetak/identitas_peserta_didik.blade.php'));
        $this->assertNotFalse($blade);

        $matched = preg_match(
            '/@if\s*\(get_setting\(\'ttd_kepsek\',.*?\)\s*(.*?)\s*@else\s*(.*?)\s*@endif/s',
            $blade,
            $matches
        );

        $this->assertSame(1, $matched, 'Blok @if/@else ttd_kepsek harus ditemukan di identitas_peserta_didik.blade.php');

        return [
            'if_branch' => trim(preg_replace('/\{\{--.*?--\}\}/s', '', $matches[1])),
            'else_branch' => trim(preg_replace('/\{\{--.*?--\}\}/s', '', $matches[2])),
        ];
    }

    public function test_if_branch_preserves_scan_ttd_image_with_tinggi_and_lebar(): void
    {
        $branches = $this->extractSignatureBranches();

        $this->assertStringContainsString('<img', $branches['if_branch']);
        $this->assertStringContainsString("get_setting('ttd_tinggi'", $branches['if_branch']);
        $this->assertStringContainsString("get_setting('ttd_lebar'", $branches['if_branch']);
        $this->assertStringContainsString('class="ttd_kepsek"', $branches['if_branch']);
    }

    public function test_else_branch_creates_real_vertical_space_in_mpdf_when_scan_ttd_not_uploaded(): void
    {
        $branches = $this->extractSignatureBranches();
        $spacerHtml = $branches['else_branch'];

        $this->assertStringNotContainsString('<div style="height:80px;">', $spacerHtml);

        $mpdfBaseline = new Mpdf(['tempDir' => sys_get_temp_dir()]);
        $mpdfBaseline->AddPage();
        $mpdfBaseline->WriteHTML('<table><tr><td><div>Kepala Sekolah</div><div><strong><u>H. SUPARNO</u></strong></div></td></tr></table>');
        $baselineY = $mpdfBaseline->y;

        $mpdfWithSpacer = new Mpdf(['tempDir' => sys_get_temp_dir()]);
        $mpdfWithSpacer->AddPage();
        $mpdfWithSpacer->WriteHTML('<table><tr><td><div>Kepala Sekolah</div>' . $spacerHtml . '<div><strong><u>H. SUPARNO</u></strong></div></td></tr></table>');
        $withSpacerY = $mpdfWithSpacer->y;

        $addedVerticalGapMm = $withSpacerY - $baselineY;

        $this->assertGreaterThanOrEqual(
            18.0,
            $addedVerticalGapMm,
            "mPDF harus memberi jarak vertikal minimal 18mm untuk TTD kepala sekolah, aktual: {$addedVerticalGapMm}mm"
        );
    }
}
