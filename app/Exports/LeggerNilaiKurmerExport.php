<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use App\Models\PesertaDidik;
use App\Models\Pembelajaran;
use App\Models\RombonganBelajar;
use App\Models\Semester;

class LeggerNilaiKurmerExport implements FromView, ShouldAutoSize
{
    use Exportable;

    /** Warna baris peringkat 1–3 di Excel (hijau, biru, kuning — dibuat muda agar teks tetap terbaca). */
    const WARNA_PERINGKAT = [
        1 => '#C6EFCE',
        2 => '#BDD7EE',
        3 => '#FFEB9C',
    ];

    public function query(array $data)
    {
        $this->rombongan_belajar = $data['rombongan_belajar'];
        $this->rombongan_belajar_id = $data['rombongan_belajar_id'];
        $this->merdeka = $data['merdeka'];
        $this->sekolah_id = $data['sekolah_id'];
		$this->semester_id = $data['semester_id'];
		$this->urut = $data['urut'] ?? 'nama';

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
            'anggota_pilihan' => function($query){
                $query->where('semester_id', $this->semester_id);
            }
        ])->orderByRaw('LOWER(nama) ASC')->get();
        // Nilai dimuat sekaligus per mapel (dulu satu query per siswa per mapel di Blade).
        $relasi_nilai = $this->merdeka ? 'all_nilai_akhir_kurmer' : 'all_nilai_akhir_pengetahuan';
		$all_pembelajaran = Pembelajaran::with(['rombongan_belajar', $relasi_nilai])->where(function($query){
            $query->whereHas('rombongan_belajar', function($query){
                $query->where('sekolah_id', $this->sekolah_id);
                $query->where('semester_id', $this->semester_id);
                $query->where('guru_id', $this->rombongan_belajar->guru_id);
            });
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->whereNull('induk_pembelajaran_id');
        })->orderBy('kelompok_id', 'asc')->orderBy('no_urut', 'asc')->get();
        $semester = Semester::find($this->semester_id);
		$params = array(
			'baris' => $this->susunBaris($data_siswa, $all_pembelajaran, $relasi_nilai),
			'all_pembelajaran'	=> $all_pembelajaran,
            'rombongan_belajar' => RombonganBelajar::with(['sekolah'])->find($this->rombongan_belajar_id),
            'merdeka' => $this->merdeka,
            'tahun_ajaran' => $semester->nama,
            'warna_peringkat' => self::WARNA_PERINGKAT,
		);
		return view('laporan.legger_nilai_kurmer', $params);
    }

    /**
     * Satu baris leger per siswa: nilai tiap mapel, total, peringkat & gaya warna sel.
     *
     * Peringkat memakai total nilai (urutan kompetisi: total sama = peringkat sama, berikutnya
     * melompat, mis. 1, 1, 3). Siswa yang belum punya nilai satu pun tidak diberi peringkat.
     * Urutan baris: nama (bawaan, seperti leger lama) atau peringkat bila diminta (?urut=peringkat).
     */
    private function susunBaris(Collection $data_siswa, Collection $all_pembelajaran, string $relasi_nilai): array
    {
        $peta_nilai = $all_pembelajaran->mapWithKeys(fn ($pembelajaran) => [
            $pembelajaran->pembelajaran_id => $pembelajaran->{$relasi_nilai}->keyBy('anggota_rombel_id'),
        ]);
        $baris = [];
        foreach ($data_siswa as $siswa) {
            $nilai = [];
            $total = 0;
            $ada_nilai = FALSE;
            foreach ($all_pembelajaran as $pembelajaran) {
                $anggota = ($pembelajaran->rombongan_belajar->jenis_rombel == 1) ? $siswa->anggota_rombel : $siswa->anggota_pilihan;
                $nilai_akhir = $anggota ? $peta_nilai[$pembelajaran->pembelajaran_id]->get($anggota->anggota_rombel_id) : NULL;
                if ($nilai_akhir && is_numeric($nilai_akhir->nilai)) {
                    $total += $nilai_akhir->nilai;
                    $ada_nilai = TRUE;
                }
                $nilai[] = $nilai_akhir ? $nilai_akhir->nilai : '-';
            }
            $absensi = $siswa->anggota_rombel?->absensi;
            $baris[] = [
                'nama' => $siswa->nama,
                'nisn' => $siswa->nisn,
                'nilai' => $nilai,
                'total' => $ada_nilai ? round($total, 2) : NULL,
                'peringkat' => NULL,
                'gaya' => '',
                'sakit' => $absensi ? $absensi->sakit : '-',
                'izin' => $absensi ? $absensi->izin : '-',
                'alpa' => $absensi ? $absensi->alpa : '-',
            ];
        }
        $total_urut = collect($baris)->pluck('total')->filter(fn ($total) => $total !== NULL)->sortDesc()->values();
        foreach ($baris as $i => $item) {
            if ($item['total'] === NULL) {
                continue;
            }
            $peringkat = $total_urut->search(fn ($total) => $total <= $item['total']) + 1;
            $baris[$i]['peringkat'] = $peringkat;
            $baris[$i]['gaya'] = isset(self::WARNA_PERINGKAT[$peringkat]) ? 'background-color: ' . self::WARNA_PERINGKAT[$peringkat] : '';
        }
        if ($this->urut === 'peringkat') {
            // usort stabil (PHP 8): peringkat sama tetap urut nama; tanpa peringkat di bawah.
            usort($baris, fn ($a, $b) => ($a['peringkat'] ?? PHP_INT_MAX) <=> ($b['peringkat'] ?? PHP_INT_MAX));
        }
        return $baris;
    }
}
