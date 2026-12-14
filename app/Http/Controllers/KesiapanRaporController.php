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
 * Monitoring → Kesiapan Rapor (Admin & Waka Kurikulum): kelengkapan rapor SEMUA rombel dalam satu tabel.
 * Hanya membaca. Hitungan sama dengan halaman wali kelas:
 * - Nilai mapel: pembelajaran rapor (kelompok_id & no_urut terisi) — siswa dihitung "dinilai" bila punya nilai_akhir
 *   pembelajaran itu (sama dengan DashboardController::anggota_dinilai). Mapel induk yang punya sub-mapel diwakili
 *   sub-mapelnya, karena nilainya berasal dari sub-mapel. Mapel agama hanya menghitung siswa beragama itu
 *   (agama_dari_mapel, sama dengan saringan input nilai); mapel agama tanpa siswa tidak dihitung.
 * - Catatan wali kelas / kokurikuler: catatan_wali (type) yang isinya tidak kosong.
 * - Ketidakhadiran: baris absensi ada (0 sakit/izin/alpa tetap dihitung terisi).
 * - Ekskul: hanya siswa yang terdaftar di rombel ekskul (jenis 51); dinilai bila ada nilai_ekstrakurikuler.
 * - Kokurikuler hanya INFORMASI (tidak menentukan status), ditampilkan bila sekolah sudah memakainya di semester ini.
 * - Kenaikan kelas hanya di semester genap.
 */
class KesiapanRaporController extends Controller
{
    /** GET api/kesiapan-rapor */
    public function index()
    {
        if ($tolak = $this->tidakBerhak()) {
            return $tolak;
        }

        return response()->json($this->hitung());
    }

    /**
     * GET api/kesiapan-rapor/walas — Wali Kelas: rombel reguler miliknya saja (guru_id dari akun yang login, bukan dari
     * permintaan), ditambah nama siswa yang belum lengkap supaya wali tahu siapa / guru mana yang perlu diingatkan.
     */
    public function walas()
    {
        $guruId = request()->user()?->guru_id;
        if (!$guruId) {
            return response()->json(['message' => 'Akun ini tidak terhubung dengan data guru.'], 403);
        }
        $data = $this->hitung($guruId);
        foreach ($data['rombel'] as &$r) {
            $r['rincian'] = $this->rincianSiswa($r, $data['genap'], $data['pakai_kokurikuler']);
        }

        return response()->json($data);
    }

    /** GET api/kesiapan-rapor/unduh — Excel: sheet ringkasan per rombel + sheet mapel yang belum lengkap. */
    public function unduh()
    {
        if ($tolak = $this->tidakBerhak()) {
            return $tolak;
        }
        $data = $this->hitung();
        $judul = 'Kesiapan Rapor '.$data['semester'];
        $ringkas = $data['ringkasan'];

        $kolomRombel = [
            ['label' => 'Rombel', 'lebar' => 24], ['label' => 'Wali Kelas', 'lebar' => 30], ['label' => 'Siswa', 'lebar' => 8],
            ['label' => 'Nilai Mapel', 'lebar' => 14], ['label' => 'Catatan Walas', 'lebar' => 14],
            ['label' => 'Ketidakhadiran', 'lebar' => 14], ['label' => 'Ekskul', 'lebar' => 12],
        ];
        if ($data['pakai_kokurikuler']) {
            $kolomRombel[] = ['label' => 'Kokurikuler (info)', 'lebar' => 16];
        }
        if ($data['genap']) {
            $kolomRombel[] = ['label' => 'Kenaikan', 'lebar' => 12];
        }
        $kolomRombel[] = ['label' => 'Status', 'lebar' => 14];
        $kolomRombel[] = ['label' => 'Yang Kurang', 'lebar' => 60];

        $barisRombel = [];
        $barisMapel = [];
        foreach ($data['rombel'] as $r) {
            $teks = fn ($k) => $k === null ? '-' : $k['isi'].'/'.$k['dari'];
            $baris = [
                $r['nama'].($r['jenis'] === 'matpil' ? ' (Mapel Pilihan)' : ''),
                $r['wali_kelas'], $r['siswa'],
                $r['mapel_lengkap'].'/'.$r['mapel_total'].' mapel',
                $teks($r['catatan']), $teks($r['absensi']), $teks($r['ekskul']),
            ];
            if ($data['pakai_kokurikuler']) {
                $baris[] = $teks($r['kokurikuler']);
            }
            if ($data['genap']) {
                $baris[] = $teks($r['kenaikan']);
            }
            $baris[] = ['siap' => 'Siap cetak', 'kurang' => 'Belum lengkap', 'kosong' => 'Tanpa siswa'][$r['status']];
            $baris[] = implode('; ', $r['kurang']);
            $barisRombel[] = $baris;
            foreach ($r['mapel'] as $m) {
                if ($m['dinilai'] < $m['target']) {
                    $barisMapel[] = [$r['nama'], $m['nama'], $m['guru'], $m['dinilai'].'/'.$m['target'], $m['target'] - $m['dinilai']];
                }
            }
        }

        $lembar = [
            new PenggunaExport($judul, $data['sekolah'], $kolomRombel, $barisRombel,
                'Hitungan sama dengan halaman wali kelas. Ekskul hanya menghitung siswa yang terdaftar di ekskul.',
                null, "{$ringkas['siap']} siap cetak, {$ringkas['kurang']} belum lengkap dari {$ringkas['total']} rombel", 'Per Rombel'),
            new PenggunaExport($judul.' — Mapel Belum Lengkap', $data['sekolah'],
                [['label' => 'Rombel', 'lebar' => 24], ['label' => 'Mata Pelajaran', 'lebar' => 40], ['label' => 'Guru', 'lebar' => 32],
                    ['label' => 'Dinilai', 'lebar' => 10], ['label' => 'Belum', 'lebar' => 8]],
                $barisMapel, 'Daftar ini bisa dipakai untuk mengingatkan guru yang belum mengisi nilai akhir.',
                null, count($barisMapel).' mapel belum lengkap', 'Mapel Belum Lengkap'),
        ];

        return Excel::download(new PenggunaWorkbook($lembar), 'kesiapan-rapor-'.$data['semester_id'].'.xlsx');
    }

    /** @param string|null $waliGuruId hanya rombel reguler yang wali kelasnya guru ini (halaman Wali Kelas) */
    private function hitung(?string $waliGuruId = null): array
    {
        $semester = Semester::find(request()->semester_id) ?? Semester::where('periode_aktif', 1)->firstOrFail();
        $sekolahId = request()->user()->sekolah_id ?? request()->sekolah_id;
        $semesterId = $semester->semester_id;
        $genap = str_ends_with($semesterId, '2');
        $ikat = ['sekolah' => $sekolahId, 'semester' => $semesterId];

        $rombel = RombonganBelajar::with(['wali_kelas' => fn ($q) => $q->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang')])
            ->where('sekolah_id', $sekolahId)->where('semester_id', $semesterId)->whereNull('deleted_at')
            ->when($waliGuruId, fn ($q) => $q->where('jenis_rombel', 1)->where('guru_id', $waliGuruId),
                fn ($q) => $q->whereIn('jenis_rombel', [1, 16]))
            ->orderBy('jenis_rombel')->orderBy('tingkat')->orderBy('nama')
            ->get(['rombongan_belajar_id', 'nama', 'tingkat', 'jenis_rombel', 'guru_id', 'kunci_nilai']);

        // Anggota aktif per rombel (reguler & mapel pilihan) — dasar semua hitungan.
        $anggota = "select a.anggota_rombel_id, a.rombongan_belajar_id, a.peserta_didik_id
            from anggota_rombel a
            join rombongan_belajar r on r.rombongan_belajar_id = a.rombongan_belajar_id and r.deleted_at is null
            join peserta_didik pd on pd.peserta_didik_id = a.peserta_didik_id and pd.deleted_at is null
            where a.deleted_at is null and r.sekolah_id = :sekolah and r.semester_id = :semester and r.jenis_rombel in (1, 16)";

        $perRombel = collect(DB::select("with ar as ($anggota)
            select ar.rombongan_belajar_id,
                count(*) as siswa,
                sum(case when exists (select 1 from catatan_wali c where c.anggota_rombel_id = ar.anggota_rombel_id
                    and c.type = 'catatan_walas' and c.deleted_at is null and coalesce(trim(c.uraian_deskripsi), '') <> '')
                    then 1 else 0 end) as catatan,
                sum(case when exists (select 1 from catatan_wali c where c.anggota_rombel_id = ar.anggota_rombel_id
                    and c.type = 'kokurikuler' and c.deleted_at is null and coalesce(trim(c.uraian_deskripsi), '') <> '')
                    then 1 else 0 end) as kokurikuler,
                sum(case when exists (select 1 from absensi x where x.anggota_rombel_id = ar.anggota_rombel_id
                    and x.deleted_at is null) then 1 else 0 end) as absensi,
                sum(case when exists (select 1 from kenaikan_kelas k where k.anggota_rombel_id = ar.anggota_rombel_id
                    and k.deleted_at is null) then 1 else 0 end) as kenaikan
            from ar group by ar.rombongan_belajar_id", $ikat))->keyBy('rombongan_belajar_id');

        // Jumlah siswa per agama per rombel: mapel agama hanya untuk siswa beragama itu (sama dengan input nilai).
        $agamaPerRombel = [];
        foreach (DB::select("with ar as ($anggota)
            select ar.rombongan_belajar_id, pd.agama_id, count(*) as jumlah
            from ar join peserta_didik pd on pd.peserta_didik_id = ar.peserta_didik_id
            group by 1, 2", $ikat) as $a) {
            $agamaPerRombel[$a->rombongan_belajar_id][(int) $a->agama_id] = (int) $a->jumlah;
        }

        $ekskul = collect(DB::select("with ar as ($anggota)
            select ar.rombongan_belajar_id, count(e.anggota_rombel_id) as anggota,
                sum(case when exists (select 1 from nilai_ekstrakurikuler n
                    where n.anggota_rombel_id = e.anggota_rombel_id and n.deleted_at is null) then 1 else 0 end) as dinilai
            from ar
            join anggota_rombel e on e.peserta_didik_id = ar.peserta_didik_id and e.deleted_at is null
            join rombongan_belajar re on re.rombongan_belajar_id = e.rombongan_belajar_id and re.deleted_at is null
                and re.jenis_rombel = 51 and re.sekolah_id = :sekolah and re.semester_id = :semester
            group by ar.rombongan_belajar_id", $ikat))->keyBy('rombongan_belajar_id');

        // Pembelajaran rapor; induk yang punya sub-mapel diganti sub-mapelnya.
        $dihitung = PembelajaranRapor::daftar($sekolahId, $semesterId, $rombel->pluck('rombongan_belajar_id'));

        $dinilai = collect(DB::select("with ar as ($anggota)
            select na.pembelajaran_id, count(distinct na.anggota_rombel_id) as jumlah
            from nilai_akhir na
            join ar on ar.anggota_rombel_id = na.anggota_rombel_id
            join pembelajaran p on p.pembelajaran_id = na.pembelajaran_id and p.rombongan_belajar_id = ar.rombongan_belajar_id
            where na.deleted_at is null and p.sekolah_id = :sekolah and p.semester_id = :semester
            group by na.pembelajaran_id", $ikat))->pluck('jumlah', 'pembelajaran_id');

        // Kokurikuler selalu ditampilkan sebagai info (tidak menentukan status), walau belum ada yang mengisi.
        $pakaiKokurikuler = true;
        $mapelPerRombel = $dihitung->groupBy('rombongan_belajar_id');

        $hasil = [];
        foreach ($rombel as $r) {
            $id = $r->rombongan_belajar_id;
            $matpil = (int) $r->jenis_rombel === 16;
            $hitung = $perRombel[$id] ?? null;
            $siswa = (int) ($hitung->siswa ?? 0);
            $mapel = ($mapelPerRombel[$id] ?? collect())->map(function ($p) use ($dinilai, $agamaPerRombel, $id, $siswa) {
                $agama = agama_dari_mapel($p->mata_pelajaran?->nama);

                return [
                    'pembelajaran_id' => $p->pembelajaran_id,
                    'agama_id' => $agama,
                    'nama' => $p->nama_mata_pelajaran,
                    'guru' => PembelajaranRapor::guru($p),
                    'dinilai' => (int) ($dinilai[$p->pembelajaran_id] ?? 0),
                    // siswa yang wajib dinilai: semua, atau hanya yang beragama sesuai mapel agama
                    'target' => $agama ? ($agamaPerRombel[$id][$agama] ?? 0) : $siswa,
                    'agama' => (bool) $agama,
                ];
            })->filter(fn ($m) => $m['target'] > 0 || !$m['agama'])->values(); // mapel agama tanpa siswa: tidak dihitung
            if ($matpil && $mapel->isEmpty()) {
                continue; // rombel mapel pilihan tanpa pembelajaran rapor tidak ditampilkan
            }
            $lengkap = $mapel->filter(fn ($m) => $m['target'] > 0 && $m['dinilai'] >= $m['target'])->count();
            $bagian = fn (?int $isi) => ['isi' => (int) $isi, 'dari' => $siswa];
            $baris = [
                'rombongan_belajar_id' => $id,
                'nama' => $r->nama,
                'tingkat' => $r->tingkat,
                'jenis' => $matpil ? 'matpil' : 'reguler',
                'wali_kelas' => $r->wali_kelas?->nama_lengkap ?? '-',
                'kunci_nilai' => (bool) $r->kunci_nilai,
                'siswa' => $siswa,
                'mapel' => $mapel,
                'mapel_total' => $mapel->count(),
                'mapel_lengkap' => $lengkap,
                'catatan' => $matpil ? null : $bagian($hitung->catatan ?? 0),
                'absensi' => $matpil ? null : $bagian($hitung->absensi ?? 0),
                'kokurikuler' => $matpil || !$pakaiKokurikuler ? null : $bagian($hitung->kokurikuler ?? 0),
                'kenaikan' => $matpil || !$genap ? null : $bagian($hitung->kenaikan ?? 0),
                'ekskul' => $matpil ? null : ['isi' => (int) ($ekskul[$id]->dinilai ?? 0), 'dari' => (int) ($ekskul[$id]->anggota ?? 0)],
            ];
            $kurang = [];
            if ($mapel->count() > $lengkap) {
                $kurang[] = ($mapel->count() - $lengkap).' mapel belum lengkap';
            }
            foreach (['catatan' => 'catatan wali kelas', 'absensi' => 'ketidakhadiran', 'kenaikan' => 'kenaikan kelas'] as $kunci => $label) {
                $k = $baris[$kunci];
                if ($k !== null && $k['isi'] < $k['dari']) {
                    $kurang[] = ($k['dari'] - $k['isi']).' siswa belum ada '.$label;
                }
            }
            $e = $baris['ekskul'];
            if ($e !== null && $e['isi'] < $e['dari']) {
                $kurang[] = ($e['dari'] - $e['isi']).' nilai ekskul belum diisi'; // per keanggotaan ekskul, bukan per siswa
            }
            $baris['kurang'] = $kurang;
            $baris['status'] = $siswa === 0 ? 'kosong' : ($kurang ? 'kurang' : 'siap');
            $hasil[] = $baris;
        }

        $status = array_count_values(array_column($hasil, 'status'));

        return [
            'sekolah' => DB::table('sekolah')->where('sekolah_id', $sekolahId)->value('nama'),
            'semester' => $semester->nama,
            'semester_id' => $semesterId,
            'genap' => $genap,
            'pakai_kokurikuler' => $pakaiKokurikuler,
            'ringkasan' => [
                'total' => count($hasil),
                'siap' => $status['siap'] ?? 0,
                'kurang' => $status['kurang'] ?? 0,
                'kosong' => $status['kosong'] ?? 0,
                'mapel_belum' => collect($hasil)->sum(fn ($r) => $r['mapel_total'] - $r['mapel_lengkap']),
            ],
            'rombel' => $hasil,
            'waktu' => now()->format('Y-m-d H:i:s'),
        ];
    }

    /** Nama siswa yang belum lengkap di satu rombel (untuk halaman Wali Kelas). Aturannya sama dengan hitung(). */
    private function rincianSiswa(array $r, bool $genap, bool $pakaiKokurikuler): array
    {
        $id = $r['rombongan_belajar_id'];
        $siswa = collect(DB::select("select a.anggota_rombel_id, a.peserta_didik_id, pd.nama, pd.nisn, pd.agama_id,
                exists (select 1 from catatan_wali c where c.anggota_rombel_id = a.anggota_rombel_id and c.type = 'catatan_walas'
                    and c.deleted_at is null and coalesce(trim(c.uraian_deskripsi), '') <> '') as catatan,
                exists (select 1 from catatan_wali c where c.anggota_rombel_id = a.anggota_rombel_id and c.type = 'kokurikuler'
                    and c.deleted_at is null and coalesce(trim(c.uraian_deskripsi), '') <> '') as kokurikuler,
                exists (select 1 from absensi x where x.anggota_rombel_id = a.anggota_rombel_id and x.deleted_at is null) as absensi,
                exists (select 1 from kenaikan_kelas k where k.anggota_rombel_id = a.anggota_rombel_id and k.deleted_at is null) as kenaikan
            from anggota_rombel a
            join peserta_didik pd on pd.peserta_didik_id = a.peserta_didik_id and pd.deleted_at is null
            where a.deleted_at is null and a.rombongan_belajar_id = ?
            order by lower(pd.nama)", [$id]));
        $nama = fn ($s) => ['nama' => $s->nama, 'nisn' => $s->nisn];
        $belum = fn (string $kolom) => $siswa->reject(fn ($s) => $s->$kolom)->map($nama)->values();

        // Siswa yang sudah punya nilai akhir per pembelajaran rombel ini.
        $sudah = [];
        foreach (DB::select("select na.pembelajaran_id, na.anggota_rombel_id from nilai_akhir na
            join pembelajaran p on p.pembelajaran_id = na.pembelajaran_id and p.rombongan_belajar_id = ?
            where na.deleted_at is null group by 1, 2", [$id]) as $n) {
            $sudah[$n->pembelajaran_id][$n->anggota_rombel_id] = true;
        }
        $mapel = [];
        foreach ($r['mapel'] as $m) {
            if ($m['dinilai'] >= $m['target']) {
                continue;
            }
            $mapel[$m['pembelajaran_id']] = $siswa
                ->filter(fn ($s) => !$m['agama_id'] || (int) $s->agama_id === $m['agama_id'])
                ->reject(fn ($s) => isset($sudah[$m['pembelajaran_id']][$s->anggota_rombel_id]))
                ->map($nama)->values();
        }

        $ekskul = collect(DB::select("select pd.nama, pd.nisn, e.nama_ekskul from anggota_rombel a
            join peserta_didik pd on pd.peserta_didik_id = a.peserta_didik_id and pd.deleted_at is null
            join anggota_rombel ae on ae.peserta_didik_id = a.peserta_didik_id and ae.deleted_at is null
            join rombongan_belajar re on re.rombongan_belajar_id = ae.rombongan_belajar_id and re.deleted_at is null
                and re.jenis_rombel = 51 and re.semester_id = (select semester_id from rombongan_belajar where rombongan_belajar_id = ?)
            join ekstrakurikuler e on e.rombongan_belajar_id = re.rombongan_belajar_id and e.deleted_at is null
            where a.deleted_at is null and a.rombongan_belajar_id = ?
              and not exists (select 1 from nilai_ekstrakurikuler n where n.anggota_rombel_id = ae.anggota_rombel_id and n.deleted_at is null)
            order by e.nama_ekskul, lower(pd.nama)", [$id, $id]))->map(fn ($x) => ['nama' => $x->nama, 'nisn' => $x->nisn, 'ekskul' => $x->nama_ekskul]);

        return [
            'catatan' => $belum('catatan'),
            'absensi' => $belum('absensi'),
            'kenaikan' => $genap ? $belum('kenaikan') : null,
            'kokurikuler' => $pakaiKokurikuler ? $belum('kokurikuler') : null,
            'ekskul' => $ekskul,
            'mapel' => $mapel,
        ];
    }

    /** Admin atau Waka Kurikulum di semester yang dipilih. */
    private function tidakBerhak()
    {
        $semester = Semester::find(request()->semester_id) ?? Semester::where('periode_aktif', 1)->first();
        if (!$semester || !request()->user()?->hasRole(['admin', 'waka'], $semester->nama)) {
            return response()->json(['message' => 'Halaman ini hanya untuk Administrator dan Waka Kurikulum.'], 403);
        }

        return null;
    }
}
