<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use App\Models\AnggotaRombel;
use App\Models\PesertaDidik;
use App\Models\Pembelajaran;
use App\Models\RombonganBelajar;
use App\Models\Semester;

class LeggerNilaiKurmerExport implements FromView, ShouldAutoSize
{
    use Exportable;
    public function query(array $data)
    {
        $this->rombongan_belajar = $data['rombongan_belajar'];
        $this->rombongan_belajar_id = $data['rombongan_belajar_id'];
        $this->merdeka = $data['merdeka'];
        $this->sekolah_id = $data['sekolah_id'];
		$this->semester_id = $data['semester_id'];
		
        return $this;
    }
	public function view(): View
    {
        $data_siswa = PesertaDidik::whereHas('anggota_rombel', function($query){
            $query->where('rombongan_belajar_id', $this->rombongan_belajar_id);
        })->with([
            'anggota_rombel' => function($query){
                $query->where('rombongan_belajar_id', $this->rombongan_belajar_id);
                $query->with(['absensi']);
            },

        ])->orderByRaw('LOWER(nama) ASC')->get();
		$pilihan = AnggotaRombel::whereIn('peserta_didik_id', $data_siswa->modelKeys())
            ->where('semester_id', $this->semester_id)
            ->whereHas('rombongan_belajar', function ($query) {
                $query->where('sekolah_id', $this->sekolah_id)
                    ->where('semester_id', $this->semester_id)
                    ->where('jenis_rombel', 16);
            })->get();
        $anggotaPerRombel = $pilihan->groupBy('rombongan_belajar_id')->map(function ($anggota) {
            return $anggota->pluck('anggota_rombel_id', 'peserta_didik_id');
        });
        $anggotaPerRombel->put($this->rombongan_belajar_id, $data_siswa->pluck('anggota_rombel.anggota_rombel_id', 'peserta_didik_id'));
        $all_pembelajaran = Pembelajaran::whereIn('rombongan_belajar_id', $anggotaPerRombel->keys())
            ->whereNotNull('kelompok_id')
            ->whereNotNull('no_urut')
            ->whereNull('induk_pembelajaran_id')
            ->orderBy('kelompok_id')->orderBy('no_urut')->get();
        $semester = Semester::find($this->semester_id);
		$params = array(
			'anggotaPerRombel' => $anggotaPerRombel,
            'data_siswa' => $data_siswa,
			'all_pembelajaran'	=> $all_pembelajaran,
            'rombongan_belajar' => RombonganBelajar::with(['sekolah'])->find($this->rombongan_belajar_id),
            'merdeka' => $this->merdeka,
            'tahun_ajaran' => $semester->nama,
		);
		return view('laporan.legger_nilai_kurmer', $params);
    }
}

