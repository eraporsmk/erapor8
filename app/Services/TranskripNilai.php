<?php

namespace App\Services;

use App\Models\PesertaDidik;
use App\Models\Ptk;
use App\Models\Sekolah;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PDF;

/**
 * Transkrip Nilai: nilai akhir rapor seorang siswa dari semua semester (Kelas X–XII, XIII bila SMK 4 tahun).
 *
 * Aturan nilai SAMA dengan cetak Rapor Akademik:
 *  - hanya pembelajaran induk (induk_pembelajaran_id NULL) yang punya kelompok & no_urut, rombel reguler (1) & matpil (16);
 *  - rombel Kurikulum Merdeka → kompetensi_id 4, rombel K13 → kompetensi_id 1 (pengetahuan).
 * Mapel digabung per mata_pelajaran_id (nama & kelompok diambil dari semester terakhir). Bila siswa mengulang kelas,
 * semester yang lebih baru menimpa semester lama untuk kolom yang sama.
 * Dipakai bersama oleh PDF (CetakController::transkrip_nilai) dan Excel (TranskripNilaiExport).
 */
class TranskripNilai
{
    private const ROMAWI = [7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII', 13 => 'XIII'];

    /**
     * @param  string[]  $pesertaDidikIds
     * @return array<string, array> keyed by peserta_didik_id: ['siswa', 'kolom', 'kelompok', 'jumlah', 'rata_rata', 'jumlah_mapel']
     */
    public function untukSiswa(array $pesertaDidikIds, string $sekolahId): array
    {
        if (!$pesertaDidikIds) {
            return [];
        }
        $baris = DB::table('nilai_akhir as n')
            ->join('anggota_rombel as a', 'a.anggota_rombel_id', '=', 'n.anggota_rombel_id')
            ->join('pembelajaran as p', 'p.pembelajaran_id', '=', 'n.pembelajaran_id')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'p.rombongan_belajar_id')
            ->join('ref.kurikulum as k', 'k.kurikulum_id', '=', 'r.kurikulum_id')
            ->join('ref.semester as s', 's.semester_id', '=', 'r.semester_id')
            ->leftJoin('ref.kelompok as g', 'g.kelompok_id', '=', 'p.kelompok_id')
            ->whereIn('a.peserta_didik_id', $pesertaDidikIds)
            ->where('a.sekolah_id', $sekolahId)
            ->whereIn('n.kompetensi_id', [1, 4])
            ->whereIn('r.jenis_rombel', [1, 16])
            ->whereNull('p.induk_pembelajaran_id')
            ->whereNotNull('p.kelompok_id')
            ->whereNotNull('p.no_urut')
            ->whereNull('n.deleted_at')
            ->whereNull('a.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereNull('r.deleted_at')
            ->select([
                'a.peserta_didik_id', 'r.semester_id', 'r.tingkat', 's.semester as semester_ke', 'k.nama_kurikulum',
                'p.mata_pelajaran_id', 'p.nama_mata_pelajaran', 'p.kelompok_id', 'p.no_urut', 'g.nama_kelompok',
                'n.kompetensi_id', 'n.nilai',
            ])
            ->orderBy('r.semester_id')
            ->get();

        $siswa = PesertaDidik::whereIn('peserta_didik_id', $pesertaDidikIds)
            ->select(['peserta_didik_id', 'sekolah_id', 'nama', 'no_induk', 'nisn', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin'])
            ->get()->keyBy('peserta_didik_id');
        $rombelReguler = $this->rombelReguler($pesertaDidikIds, $sekolahId);
        $barisPerSiswa = $baris->groupBy('peserta_didik_id');

        $hasil = [];
        foreach ($pesertaDidikIds as $pdId) {
            if (!isset($siswa[$pdId])) {
                continue;
            }
            $hasil[$pdId] = $this->susun($siswa[$pdId], $barisPerSiswa->get($pdId, collect()), $rombelReguler->get($pdId, collect()));
        }
        return $hasil;
    }

    /**
     * PDF transkrip satu siswa (mPDF): logo sekolah sebagai watermark samar di tengah halaman.
     * @return \Mccarlosen\LaravelMpdf\LaravelMpdf|null null bila siswa tidak ada di sekolah ini
     */
    public function pdf(string $pesertaDidikId, string $sekolahId)
    {
        $t = $this->untukSiswa([$pesertaDidikId], $sekolahId)[$pesertaDidikId] ?? null;
        if (!$t) {
            return null;
        }
        $kop = $this->identitasSekolah($sekolahId);
        $pdf = PDF::loadView('cetak.transkrip_nilai', ['t' => $t, 'kop' => $kop], [], [
            'format' => $this->setelan($sekolahId)['kertas'] === 'F4' ? [215, 330] : 'A4', // F4/folio 215 × 330 mm
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 12,
            'margin_bottom' => 15,
            'margin_header' => 5,
            'margin_footer' => 6,
        ]);
        $mpdf = $pdf->getMpdf();
        if ($kop['logo_sekolah'] && ($ukuran = @getimagesize($kop['logo_sekolah'])) && $ukuran[0] > 0) {
            $lebar = 110; // mm, rasio gambar dijaga
            $mpdf->SetWatermarkImage($kop['logo_sekolah'], 0.07, [$lebar, round($lebar * $ukuran[1] / $ukuran[0], 1)]);
            $mpdf->showWatermarkImage = true;
        }
        $mpdf->defaultfooterfontsize = 7;
        $mpdf->defaultfooterline = 0;
        $mpdf->SetFooter('Transkrip Nilai - ' . strtoupper($t['siswa']->nama) . '|{PAGENO}|Dicetak dari ' . config('app.name'));
        return $pdf;
    }

    /** Setelan transkrip per sekolah (halaman Transkrip Nilai). */
    public function setelan(string $sekolahId): array
    {
        return [
            'nomor' => (string) get_setting('transkrip_nomor', $sekolahId),
            'tanggal' => get_setting('transkrip_tanggal', $sekolahId),
            'desimal' => (int) (get_setting('transkrip_desimal', $sekolahId) ?? 2) === 0 ? 0 : 2,
            'kertas' => get_setting('transkrip_kertas', $sekolahId) === 'F4' ? 'F4' : 'A4',
        ];
    }

    /**
     * Kop, tanda tangan & tanggal yang sama untuk semua transkrip satu sekolah.
     * Kop: Gambar Kop unggahan (Pengaturan Umum) bila ada; selain itu otomatis
     * "PEMERINTAH PROVINSI <provinsi sekolah> / DINAS PENDIDIKAN / NAMA SEKOLAH / alamat",
     * logo dinas kiri (bawaan Tut Wuri bila belum diunggah), logo sekolah kanan.
     */
    public function identitasSekolah(string $sekolahId): array
    {
        $sekolah = Sekolah::find($sekolahId);
        $semesterAktif = semester_id();
        $guruKasek = DB::table('kasek')->where('sekolah_id', $sekolahId)->where('semester_id', $semesterAktif)->value('guru_id')
            ?? $sekolah?->guru_id;
        $kasek = $guruKasek ? Ptk::find($guruKasek) : null;
        $jabatan = get_setting('jabatan', $sekolahId, $semesterAktif) ?: 'Kepala Sekolah';
        $setelan = $this->setelan($sekolahId);
        $tanggal = $setelan['tanggal'] ? Carbon::parse($setelan['tanggal']) : Carbon::now();
        $provinsi = trim(preg_replace('/^Prov(insi|\.)?\s*/i', '', (string) $sekolah?->provinsi));

        return [
            'sekolah' => $sekolah,
            'kop_gambar' => $this->berkasPublik(get_setting('kop_gambar', $sekolahId)),
            'kop_provinsi' => $provinsi !== '' ? 'PEMERINTAH PROVINSI ' . strtoupper($provinsi) : null,
            'logo_sekolah' => $this->berkasPublik(get_setting('logo_sekolah', $sekolahId))
                ?? ($sekolah?->logo_sekolah ? $this->berkasPublik('/storage/images/' . $sekolah->logo_sekolah) : null),
            'logo_dinas' => $this->berkasPublik(get_setting('logo_dinas', $sekolahId)) ?? $this->berkasPublik('/images/logo/tutwuri.png'),
            'nomor' => $setelan['nomor'],
            'tahun' => $tanggal->year,
            'desimal' => $setelan['desimal'],
            'kepala_sekolah' => $kasek,
            'jabatan' => $jabatan,
            'ttd_kepsek' => $this->berkasPublik(get_setting('ttd_kepsek', $sekolahId, $semesterAktif)),
            'ttd_tinggi' => get_setting('ttd_tinggi', $sekolahId, $semesterAktif),
            'ttd_lebar' => get_setting('ttd_lebar', $sekolahId, $semesterAktif),
            'tempat' => trim(str_replace('Kab. ', '', (string) $sekolah?->kabupaten)),
            'tanggal' => $tanggal->translatedFormat('d F Y'),
        ];
    }

    /** Nomor surat per siswa dari format admin: {nis}, {nisn}, {tahun} diganti. Kosong = baris Nomor tidak tampil. */
    public static function nomorSurat(string $format, PesertaDidik $siswa, int $tahun): string
    {
        return trim(strtr($format, ['{nis}' => (string) $siswa->no_induk, '{nisn}' => (string) $siswa->nisn, '{tahun}' => (string) $tahun]));
    }

    /** Rata-rata sesuai pilihan admin: dibulatkan (0) atau 2 desimal, koma desimal Indonesia. */
    public static function formatRata(?float $nilai, int $desimal): string
    {
        return $nilai === null ? '' : number_format($nilai, $desimal, ',', '.');
    }

    /** Tingkat → angka Romawi kelas (10 → "X"). */
    public static function labelKelas(int $tingkat): string
    {
        return self::ROMAWI[$tingkat] ?? (string) $tingkat;
    }

    private function susun(PesertaDidik $pd, Collection $baris, Collection $rombel): array
    {
        // Rombel Merdeka → kompetensi 4, K13 → kompetensi 1 (sama dengan Rapor Akademik).
        $baris = $baris->filter(fn ($b) => (int) $b->kompetensi_id === (merdeka($b->nama_kurikulum) ? 4 : 1));

        $tingkat = $baris->pluck('tingkat')->merge($rombel->pluck('tingkat'))->map(fn ($t) => (int) $t)->filter();
        $dari = min(10, $tingkat->min() ?? 10);
        $sampai = max(12, $tingkat->max() ?? 12);
        $kolom = [];
        for ($t = $dari; $t <= $sampai; $t++) {
            foreach ([1, 2] as $smt) {
                $kolom[] = ['kunci' => $t . '-' . $smt, 'kelas' => self::labelKelas($t), 'semester' => $smt];
            }
        }

        $mapel = [];
        foreach ($baris as $b) { // urut semester_id naik → semester terbaru menimpa
            $id = (string) $b->mata_pelajaran_id;
            $mapel[$id]['nama'] = $b->nama_mata_pelajaran;
            $mapel[$id]['kelompok_id'] = (int) $b->kelompok_id;
            $mapel[$id]['kelompok'] = $b->nama_kelompok ?: 'Lainnya';
            $mapel[$id]['no_urut'] = (int) $b->no_urut;
            $mapel[$id]['nilai'][$b->tingkat . '-' . $b->semester_ke] = (float) $b->nilai;
        }
        foreach ($mapel as &$m) {
            $nilai = array_values($m['nilai']);
            $m['rata_rata'] = $nilai ? round(array_sum($nilai) / count($nilai), 2) : null;
        }
        unset($m);
        uasort($mapel, fn ($a, $b) => [$a['kelompok_id'], $a['no_urut'], $a['nama']] <=> [$b['kelompok_id'], $b['no_urut'], $b['nama']]);

        $kelompok = [];
        foreach ($mapel as $m) {
            $kelompok[$m['kelompok']][] = $m;
        }
        $rataMapel = array_filter(array_column($mapel, 'rata_rata'), fn ($v) => $v !== null);

        $terakhir = $rombel->last();
        $pertama = $rombel->first();
        return [
            'siswa' => $pd,
            'kolom' => $kolom,
            'kelompok' => $kelompok,
            'jumlah_mapel' => count($rataMapel),
            'jumlah' => round(array_sum($rataMapel), 2),
            'rata_rata' => $rataMapel ? round(array_sum($rataMapel) / count($rataMapel), 2) : null,
            'kelas_terakhir' => $terakhir?->nama,
            'program_keahlian' => $terakhir?->nama_jurusan_sp,
            'tahun_masuk' => $pertama ? $pertama->tahun_ajaran_id . '/' . ($pertama->tahun_ajaran_id + 1) : null,
        ];
    }

    /** Rombel reguler tiap siswa (urut semester) → kelas terakhir, program keahlian, tahun masuk. */
    private function rombelReguler(array $pesertaDidikIds, string $sekolahId): Collection
    {
        return DB::table('anggota_rombel as a')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'a.rombongan_belajar_id')
            ->join('ref.semester as s', 's.semester_id', '=', 'r.semester_id')
            ->leftJoin('jurusan_sp as j', 'j.jurusan_sp_id', '=', 'r.jurusan_sp_id')
            ->whereIn('a.peserta_didik_id', $pesertaDidikIds)
            ->where('a.sekolah_id', $sekolahId)
            ->where('r.jenis_rombel', 1)
            ->whereNull('a.deleted_at')
            ->whereNull('r.deleted_at')
            ->orderBy('r.semester_id')
            ->get(['a.peserta_didik_id', 'r.nama', 'r.tingkat', 's.tahun_ajaran_id', 'j.nama_jurusan_sp'])
            ->groupBy('peserta_didik_id');
    }

    /** "/storage/images/x.png" → path disk bila berkasnya ada (mPDF butuh path lokal). */
    private function berkasPublik(?string $url): ?string
    {
        if (!$url) {
            return null;
        }
        $path = public_path(ltrim($url, '/'));
        return is_file($path) ? $path : null;
    }
}
