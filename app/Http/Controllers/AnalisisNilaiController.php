<?php

namespace App\Http\Controllers;

use App\Exports\PenggunaExport;
use App\Exports\PenggunaWorkbook;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Services\PembelajaranRapor;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Monitoring → Analisis Nilai (Admin & Waka Kurikulum). Hanya membaca nilai akhir rapor.
 * - Per kelas & mapel: jumlah dinilai, rata-rata, terendah, tertinggi, simpangan, di bawah batas tuntas, sebaran nilai,
 *   dan tanda isian janggal (semua nilai sama, ≥ 90% siswa nilainya sama persis, ada nilai 0, separuh lebih di bawah
 *   batas). Nilai rapor yang rapat (mis. 82–86) itu wajar, jadi yang ditandai hanya nilai yang sama persis.
 * - Rekap per mapel, rekap per kelas, dan siswa yang banyak nilainya di bawah batas tuntas (bahan remedial).
 * Pembelajaran yang dihitung sama dengan Kesiapan Rapor (PembelajaranRapor). Nilai yang dipakai: nilai akhir
 * Kurikulum Merdeka (kompetensi 4); bila tidak ada, nilai pengetahuan (1) / nilai induk (99).
 * Batas tuntas: KKM pembelajaran bila diisi (> 0), selain itu "batas" dari halaman (bawaan 75).
 */
class AnalisisNilaiController extends Controller
{
    private const BATAS_BAWAAN = 75;
    private const SEBARAN = [['< 60', 0, 59.999], ['60–69', 60, 69.999], ['70–79', 70, 79.999], ['80–89', 80, 89.999], ['90–100', 90, 1000]];
    private const TANDA = [
        'seragam' => 'Semua nilai sama',
        'hampir_seragam' => 'Hampir semua sama (≥ 90%)',
        'nol' => 'Ada nilai 0',
        'banyak_bawah' => 'Separuh lebih di bawah batas tuntas',
    ];

    /** GET api/analisis-nilai?semester_id=&batas= */
    public function index()
    {
        if ($tolak = $this->tidakBerhak()) {
            return $tolak;
        }

        return response()->json($this->hitung());
    }

    /** GET api/analisis-nilai/unduh?semester_id=&batas= */
    public function unduh()
    {
        if ($tolak = $this->tidakBerhak()) {
            return $tolak;
        }
        $d = $this->hitung();
        $judul = 'Analisis Nilai '.$d['semester'];
        $catatan = 'Batas tuntas '.$d['batas'].' (KKM pembelajaran dipakai bila diisi). Nilai akhir rapor.';
        $k = fn ($label, $lebar) => compact('label', 'lebar');

        $lembar = [
            new PenggunaExport($judul, $d['sekolah'],
                [$k('Rombel', 22), $k('Mata Pelajaran', 36), $k('Guru', 30), $k('Dinilai', 9), $k('Rata-rata', 10),
                    $k('Terendah', 10), $k('Tertinggi', 10), $k('Batas', 8), $k('Di Bawah Batas Tuntas', 14), $k('Tanda', 40)],
                array_map(fn ($p) => [$p['rombel'], $p['mapel'], $p['guru'], $p['dinilai'], $p['rata'], $p['min'], $p['max'],
                    $p['batas'], $p['bawah'].' ('.$p['persen_bawah'].'%)', implode(', ', array_map(fn ($t) => self::TANDA[$t], $p['tanda']))],
                    $d['pembelajaran']),
                $catatan, null, count($d['pembelajaran']).' kelas-mapel, '.$d['ringkasan']['perlu_perhatian'].' perlu perhatian', 'Per Kelas & Mapel'),
            new PenggunaExport($judul.' — Rekap Mapel', $d['sekolah'],
                [$k('Mata Pelajaran', 36), $k('Kelas', 8), $k('Dinilai', 9), $k('Rata-rata', 10), $k('Terendah', 10),
                    $k('Tertinggi', 10), $k('Di Bawah Batas Tuntas', 14)],
                array_map(fn ($m) => [$m['mapel'], $m['kelas'], $m['dinilai'], $m['rata'], $m['min'], $m['max'],
                    $m['bawah'].' ('.$m['persen_bawah'].'%)'], $d['mapel']),
                $catatan, null, count($d['mapel']).' mapel', 'Rekap Mapel'),
            new PenggunaExport($judul.' — Rekap Kelas', $d['sekolah'],
                [$k('Rombel', 22), $k('Wali Kelas', 30), $k('Siswa', 8), $k('Rata-rata', 10), $k('Siswa Ada Nilai di Bawah Batas Tuntas', 16),
                    $k('Mapel Rata-rata Terendah', 40)],
                array_map(fn ($r) => [$r['rombel'], $r['wali_kelas'], $r['siswa'], $r['rata'], $r['siswa_bawah'],
                    $r['mapel_terendah'] ? $r['mapel_terendah']['mapel'].' ('.$r['mapel_terendah']['rata'].')' : '-'], $d['rombel']),
                $catatan, null, count($d['rombel']).' rombel', 'Rekap Kelas'),
            new PenggunaExport($judul.' — Siswa Perlu Perhatian', $d['sekolah'],
                [$k('Nama', 32), $k('NISN', 14), $k('Kelas', 18), $k('Jumlah Mapel di Bawah Batas Tuntas', 14), $k('Rata-rata', 10),
                    $k('Mapel di Bawah Batas Tuntas', 70)],
                array_map(fn ($s) => [$s['nama'], $s['nisn'], $s['kelas'], $s['jumlah_bawah'], $s['rata'],
                    implode('; ', array_map(fn ($m) => $m['mapel'].' '.$m['nilai'], $s['mapel_bawah']))], $d['siswa']),
                'Bahan remedial / bimbingan. '.$catatan, null, count($d['siswa']).' siswa', 'Siswa Perlu Perhatian'),
        ];

        return Excel::download(new PenggunaWorkbook($lembar), 'analisis-nilai-'.$d['semester_id'].'.xlsx');
    }

    private function hitung(): array
    {
        $semester = Semester::find(request()->semester_id) ?? Semester::where('periode_aktif', 1)->firstOrFail();
        $sekolahId = request()->user()->sekolah_id ?? request()->sekolah_id;
        $semesterId = $semester->semester_id;
        $batas = (float) request()->input('batas', self::BATAS_BAWAAN);
        $batas = $batas > 0 && $batas <= 100 ? $batas : self::BATAS_BAWAAN;
        $ikat = ['sekolah' => $sekolahId, 'semester' => $semesterId];

        $rombel = RombonganBelajar::with(['wali_kelas' => fn ($q) => $q->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang')])
            ->where('sekolah_id', $sekolahId)->where('semester_id', $semesterId)->whereIn('jenis_rombel', [1, 16])->whereNull('deleted_at')
            ->orderBy('jenis_rombel')->orderBy('tingkat')->orderBy('nama')
            ->get(['rombongan_belajar_id', 'nama', 'tingkat', 'jenis_rombel', 'guru_id'])->keyBy('rombongan_belajar_id');
        $pembelajaran = PembelajaranRapor::daftar($sekolahId, $semesterId, $rombel->keys())->keyBy('pembelajaran_id');

        // Satu nilai per siswa per pembelajaran (kompetensi 4, lalu 1, lalu 99), hanya anggota aktif rombel itu.
        $nilai = DB::select("select distinct on (na.anggota_rombel_id, na.pembelajaran_id)
                na.pembelajaran_id, a.peserta_didik_id, na.nilai::float as nilai
            from nilai_akhir na
            join anggota_rombel a on a.anggota_rombel_id = na.anggota_rombel_id and a.deleted_at is null
            join peserta_didik pd on pd.peserta_didik_id = a.peserta_didik_id and pd.deleted_at is null
            join pembelajaran p on p.pembelajaran_id = na.pembelajaran_id and p.rombongan_belajar_id = a.rombongan_belajar_id
            where na.deleted_at is null and na.nilai is not null and na.kompetensi_id in (1, 4, 99)
              and p.sekolah_id = :sekolah and p.semester_id = :semester
            order by na.anggota_rombel_id, na.pembelajaran_id, case na.kompetensi_id when 4 then 0 when 1 then 1 else 2 end", $ikat);

        // Siswa: nama, NISN, kelas reguler.
        $siswa = collect(DB::select("select distinct on (pd.peserta_didik_id) pd.peserta_didik_id, pd.nama, pd.nisn, r.nama as kelas,
                r.tingkat, r.rombongan_belajar_id
            from anggota_rombel a
            join peserta_didik pd on pd.peserta_didik_id = a.peserta_didik_id and pd.deleted_at is null
            join rombongan_belajar r on r.rombongan_belajar_id = a.rombongan_belajar_id and r.deleted_at is null
            where a.deleted_at is null and r.sekolah_id = :sekolah and r.semester_id = :semester and r.jenis_rombel = 1
            order by pd.peserta_didik_id, r.nama", $ikat))->keyBy('peserta_didik_id');
        $jumlahSiswa = collect(DB::select("select a.rombongan_belajar_id, count(*) as jumlah
            from anggota_rombel a
            join peserta_didik pd on pd.peserta_didik_id = a.peserta_didik_id and pd.deleted_at is null
            join rombongan_belajar r on r.rombongan_belajar_id = a.rombongan_belajar_id and r.deleted_at is null
            where a.deleted_at is null and r.sekolah_id = :sekolah and r.semester_id = :semester and r.jenis_rombel in (1, 16)
            group by 1", $ikat))->pluck('jumlah', 'rombongan_belajar_id');

        $perPembelajaran = [];
        foreach ($nilai as $n) {
            if (isset($pembelajaran[$n->pembelajaran_id])) {
                $perPembelajaran[$n->pembelajaran_id][] = $n;
            }
        }

        $hasil = [];
        $perSiswa = [];
        foreach ($pembelajaran as $id => $p) {
            $baris = $perPembelajaran[$id] ?? [];
            if (!$baris) {
                continue; // belum dinilai sama sekali: urusan Kesiapan Rapor
            }
            $r = $rombel[$p->rombongan_belajar_id];
            $batasP = (float) $p->kkm > 0 ? (float) $p->kkm : $batas;
            $angka = array_map(fn ($n) => $n->nilai, $baris);
            $stat = $this->statistik($angka);
            $bawah = [];
            foreach ($baris as $n) {
                if ($n->nilai < $batasP) {
                    $s = $siswa[$n->peserta_didik_id] ?? null;
                    $bawah[] = ['nama' => $s->nama ?? '-', 'nisn' => $s->nisn ?? '-', 'kelas' => $s->kelas ?? '-',
                        'nilai' => $this->angka($n->nilai)];
                    $perSiswa[$n->peserta_didik_id]['bawah'][] = ['mapel' => $p->nama_mata_pelajaran, 'nilai' => $this->angka($n->nilai)];
                }
                $perSiswa[$n->peserta_didik_id]['nilai'][] = $n->nilai;
            }
            usort($bawah, fn ($a, $b) => $a['nilai'] <=> $b['nilai']);
            $tanda = [];
            if ($stat['n'] >= 5 && $stat['beda'] === 1) {
                $tanda[] = 'seragam';
            } elseif ($stat['n'] >= 10 && $stat['modus'] >= 0.9 * $stat['n']) {
                $tanda[] = 'hampir_seragam';
            }
            if ($stat['min'] == 0) {
                $tanda[] = 'nol';
            }
            if (count($bawah) * 2 > $stat['n']) {
                $tanda[] = 'banyak_bawah';
            }
            $hasil[] = [
                'pembelajaran_id' => $id,
                'rombongan_belajar_id' => $r->rombongan_belajar_id,
                'rombel' => $r->nama,
                'tingkat' => $r->tingkat,
                'matpil' => (int) $r->jenis_rombel === 16,
                'mapel' => $p->nama_mata_pelajaran,
                'guru' => PembelajaranRapor::guru($p),
                'dinilai' => $stat['n'],
                'siswa' => (int) ($jumlahSiswa[$r->rombongan_belajar_id] ?? 0),
                'rata' => $stat['rata'],
                'min' => $stat['min'],
                'max' => $stat['max'],
                'sd' => $stat['sd'],
                'batas' => $this->angka($batasP),
                'bawah' => count($bawah),
                'persen_bawah' => round(count($bawah) * 100 / $stat['n']),
                'sebaran' => $this->sebaran($angka),
                'siswa_bawah' => $bawah,
                'tanda' => $tanda,
                '_angka' => $angka,
            ];
        }

        // Rekap per mapel (nama mapel sama di beberapa kelas digabung).
        $mapel = collect($hasil)->groupBy(fn ($h) => mb_strtolower(trim($h['mapel'])))->map(function ($g) {
            $angka = $g->pluck('_angka')->flatten()->all();
            $stat = $this->statistik($angka);
            $bawah = $g->sum('bawah');

            return ['mapel' => $g->first()['mapel'], 'kelas' => $g->count(), 'dinilai' => $stat['n'], 'rata' => $stat['rata'],
                'min' => $stat['min'], 'max' => $stat['max'], 'bawah' => $bawah, 'persen_bawah' => round($bawah * 100 / $stat['n']),
                'sebaran' => $this->sebaran($angka)];
        })->sortBy('rata')->values()->all();

        // Rekap per rombel reguler (mapel pilihan ikut dihitung di kelas reguler siswanya).
        $rekapRombel = [];
        foreach ($rombel->where('jenis_rombel', 1) as $r) {
            $milik = collect($hasil)->where('rombongan_belajar_id', $r->rombongan_belajar_id);
            $idSiswa = $siswa->where('rombongan_belajar_id', $r->rombongan_belajar_id)->keys();
            $angka = $idSiswa->flatMap(fn ($sid) => $perSiswa[$sid]['nilai'] ?? [])->all();
            if (!$angka) {
                continue;
            }
            $terendah = $milik->sortBy('rata')->first();
            $rekapRombel[] = [
                'rombel' => $r->nama,
                'tingkat' => $r->tingkat,
                'wali_kelas' => $r->wali_kelas?->nama_lengkap ?? '-',
                'siswa' => $idSiswa->count(),
                'rata' => $this->statistik($angka)['rata'],
                'siswa_bawah' => $idSiswa->filter(fn ($sid) => !empty($perSiswa[$sid]['bawah']))->count(),
                'mapel_terendah' => $terendah ? ['mapel' => $terendah['mapel'], 'rata' => $terendah['rata']] : null,
            ];
        }

        // Siswa dengan nilai di bawah batas tuntas, terbanyak lebih dulu.
        $siswaBawah = [];
        foreach ($perSiswa as $sid => $x) {
            if (empty($x['bawah'])) {
                continue;
            }
            $s = $siswa[$sid] ?? null;
            usort($x['bawah'], fn ($a, $b) => $a['nilai'] <=> $b['nilai']);
            $siswaBawah[] = [
                'nama' => $s->nama ?? '-', 'nisn' => $s->nisn ?? '-', 'kelas' => $s->kelas ?? '-', 'tingkat' => $s->tingkat ?? null,
                'jumlah_bawah' => count($x['bawah']), 'rata' => $this->statistik($x['nilai'])['rata'], 'mapel_bawah' => $x['bawah'],
            ];
        }
        usort($siswaBawah, fn ($a, $b) => [$b['jumlah_bawah'], $a['rata']] <=> [$a['jumlah_bawah'], $b['rata']]);

        $semua = array_map(fn ($n) => $n->nilai, array_merge(...array_values($perPembelajaran ?: [[]])));
        foreach ($hasil as &$h) {
            unset($h['_angka']);
        }

        return [
            'sekolah' => DB::table('sekolah')->where('sekolah_id', $sekolahId)->value('nama'),
            'semester' => $semester->nama,
            'semester_id' => $semesterId,
            'batas' => $this->angka($batas),
            'tanda_label' => self::TANDA,
            'sebaran_label' => array_column(self::SEBARAN, 0),
            'ringkasan' => [
                'rata' => $semua ? $this->statistik($semua)['rata'] : null,
                'nilai' => count($semua),
                'kelas_mapel' => count($hasil),
                'perlu_perhatian' => count(array_filter($hasil, fn ($h) => $h['tanda'])),
                'siswa_bawah' => count($siswaBawah),
                'sebaran' => $this->sebaran($semua),
            ],
            'pembelajaran' => $hasil,
            'mapel' => $mapel,
            'rombel' => $rekapRombel,
            'siswa' => $siswaBawah,
            'waktu' => now()->format('Y-m-d H:i:s'),
        ];
    }

    private function statistik(array $angka): array
    {
        $n = count($angka);
        $rata = array_sum($angka) / $n;
        $sd = sqrt(array_sum(array_map(fn ($x) => ($x - $rata) ** 2, $angka)) / $n);
        $frekuensi = array_count_values(array_map('strval', $angka));

        return ['n' => $n, 'rata' => round($rata, 1), 'min' => $this->angka(min($angka)), 'max' => $this->angka(max($angka)),
            'sd' => round($sd, 1), 'beda' => count($frekuensi), 'modus' => max($frekuensi)];
    }

    private function sebaran(array $angka): array
    {
        $hasil = array_fill(0, count(self::SEBARAN), 0);
        foreach ($angka as $x) {
            foreach (self::SEBARAN as $i => [, $dari, $sampai]) {
                if ($x >= $dari && $x <= $sampai) {
                    $hasil[$i]++;
                    break;
                }
            }
        }

        return $hasil;
    }

    /** 80.0 → 80, 80.5 → 80.5 */
    private function angka(float $x): float|int
    {
        return floor($x) == $x ? (int) $x : round($x, 2);
    }

    /** Admin atau Waka Kurikulum di semester yang dipilih (sama dengan Kesiapan Rapor). */
    private function tidakBerhak()
    {
        $semester = Semester::find(request()->semester_id) ?? Semester::where('periode_aktif', 1)->first();
        if (!$semester || !request()->user()?->hasRole(['admin', 'waka'], $semester->nama)) {
            return response()->json(['message' => 'Halaman ini hanya untuk Administrator dan Waka Kurikulum.'], 403);
        }

        return null;
    }
}
