<?php

namespace Tests\Feature;

use App\Exports\LeggerNilaiKurmerExport;
use App\Exports\LeggerNilaiSheetExport;
use App\Models\RombonganBelajar;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegerPilihanTest extends TestCase
{
    public function test_exports_show_both_elective_grades_from_their_actual_groups(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::statement("ATTACH DATABASE ':memory:' AS ref");
        $tables = [
            'ref.semester' => 'semester_id, nama',
            'sekolah' => 'sekolah_id, nama, npsn',
            'rombongan_belajar' => 'rombongan_belajar_id, sekolah_id, semester_id, guru_id, jenis_rombel, nama',
            'peserta_didik' => 'peserta_didik_id, nama, nisn',
            'anggota_rombel' => 'anggota_rombel_id, peserta_didik_id, rombongan_belajar_id, semester_id',
            'absensi' => 'anggota_rombel_id',
            'pembelajaran' => 'pembelajaran_id, rombongan_belajar_id, nama_mata_pelajaran, kelompok_id, no_urut, induk_pembelajaran_id',
            'nilai_akhir' => 'pembelajaran_id, anggota_rombel_id, kompetensi_id, nilai',
        ];
        foreach ($tables as $table => $columns) {
            DB::statement("CREATE TABLE $table (" . str_replace(', ', ' TEXT, ', $columns) . ' TEXT, deleted_at TEXT)');
        }
        DB::statement("INSERT INTO ref.semester VALUES ('s','Semester',NULL)");
        DB::statement("INSERT INTO sekolah VALUES ('k','Sekolah','123',NULL)");
        DB::statement("INSERT INTO peserta_didik VALUES ('p','Siswa','123',NULL)");
        foreach (['Utama','PilihanA','PilihanB','Lain'] as $i => $name) {
            DB::table('rombongan_belajar')->insert(['rombongan_belajar_id'=>$name,'sekolah_id'=>'k','semester_id'=>'s','guru_id'=>$i === 2 ? 'lain' : 'wali','jenis_rombel'=>$i === 0 ? 1 : 16,'nama'=>$name]);
            DB::table('pembelajaran')->insert(['pembelajaran_id'=>$name,'rombongan_belajar_id'=>$name,'nama_mata_pelajaran'=>$name,'kelompok_id'=>1,'no_urut'=>$i]);
            if ($name === 'Lain') continue;
            DB::table('anggota_rombel')->insert(['anggota_rombel_id'=>$name,'peserta_didik_id'=>'p','rombongan_belajar_id'=>$name,'semester_id'=>'s']);
            DB::table('nilai_akhir')->insert(['pembelajaran_id'=>$name,'anggota_rombel_id'=>$name,'kompetensi_id'=>4,'nilai'=>80+$i]);
        }
        $params = ['rombongan_belajar'=>RombonganBelajar::findOrFail('Utama'),'rombongan_belajar_id'=>'Utama','semester_id'=>'s','sekolah_id'=>'k','sheet_name'=>'Utama','merdeka'=>true];
        foreach ([(new LeggerNilaiKurmerExport)->query($params), new LeggerNilaiSheetExport($params)] as $export) {
            $html = $export->view()->render();
            foreach (['PilihanA','PilihanB','80','81','82'] as $expected) {
                $this->assertStringContainsString(">$expected<", $html);
            }
            $this->assertStringNotContainsString('>Lain<', $html);
        }
    }
}
