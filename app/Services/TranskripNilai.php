<?php

namespace App\Services;

use App\Models\PesertaDidik;
use App\Models\Ptk;
use App\Models\Sekolah;
use App\Models\TranskripNilaiManual;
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
 * Nilai isian Admin (tabel transkrip_nilai_manual, lewat Edit Nilai / impor Excel) mengisi sel kosong atau menimpa
 * nilai rapor HANYA di transkrip — nilai rapor (nilai_akhir) tidak pernah diubah.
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

        // Mapel yang dijadwalkan tiap semester (walau nilainya belum diisi) → daftar isian & template impor.
        $diharapkan = DB::table('anggota_rombel as a')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'a.rombongan_belajar_id')
            ->join('pembelajaran as p', 'p.rombongan_belajar_id', '=', 'r.rombongan_belajar_id')
            ->join('ref.semester as s', 's.semester_id', '=', 'r.semester_id')
            ->leftJoin('ref.kelompok as g', 'g.kelompok_id', '=', 'p.kelompok_id')
            ->whereIn('a.peserta_didik_id', $pesertaDidikIds)
            ->where('a.sekolah_id', $sekolahId)
            ->whereIn('r.jenis_rombel', [1, 16])
            ->whereNull('p.induk_pembelajaran_id')
            ->whereNotNull('p.kelompok_id')
            ->whereNotNull('p.no_urut')
            ->whereNull('a.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereNull('r.deleted_at')
            ->select([
                'a.peserta_didik_id', 'r.tingkat', 's.semester as semester_ke',
                'p.mata_pelajaran_id', 'p.nama_mata_pelajaran', 'p.kelompok_id', 'p.no_urut', 'g.nama_kelompok',
            ])
            ->orderBy('r.semester_id')
            ->get();

        $manual = DB::table('transkrip_nilai_manual as m')
            ->leftJoin('ref.kelompok as g', 'g.kelompok_id', '=', 'm.kelompok_id')
            ->whereIn('m.peserta_didik_id', $pesertaDidikIds)
            ->where('m.sekolah_id', $sekolahId)
            ->select([
                'm.peserta_didik_id', 'm.tingkat', 'm.semester as semester_ke', 'm.mata_pelajaran_id',
                'm.nama_mata_pelajaran', 'm.kelompok_id', 'm.no_urut', 'g.nama_kelompok', 'm.nilai',
            ])
            ->get();

        $siswa = PesertaDidik::whereIn('peserta_didik_id', $pesertaDidikIds)
            ->select(['peserta_didik_id', 'sekolah_id', 'nama', 'no_induk', 'nisn', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin', 'agama_id', 'photo'])
            ->get()->keyBy('peserta_didik_id');
        // Mapel agama hanya untuk siswa seagama (aturan e-Rapor filter_agama_siswa) — rombel memuat semua mapel agama.
        $agamaMapel = $this->agamaMapel($diharapkan->pluck('mata_pelajaran_id')->unique()->all());
        $diharapkan = $diharapkan->reject(fn ($b) => isset($agamaMapel[$b->mata_pelajaran_id])
            && ($agamaSiswa = $siswa[$b->peserta_didik_id]->agama_id ?? null)
            && (int) $agamaMapel[$b->mata_pelajaran_id] !== (int) $agamaSiswa);
        $rombelReguler = $this->rombelReguler($pesertaDidikIds, $sekolahId);
        $barisPerSiswa = $baris->groupBy('peserta_didik_id');
        $diharapkanPerSiswa = $diharapkan->groupBy('peserta_didik_id');
        $manualPerSiswa = $manual->groupBy('peserta_didik_id');

        $hasil = [];
        foreach ($pesertaDidikIds as $pdId) {
            if (!isset($siswa[$pdId])) {
                continue;
            }
            $hasil[$pdId] = $this->susun(
                $siswa[$pdId],
                $barisPerSiswa->get($pdId, collect()),
                $diharapkanPerSiswa->get($pdId, collect()),
                $manualPerSiswa->get($pdId, collect()),
                $rombelReguler->get($pdId, collect())
            );
        }
        return $hasil;
    }

    /**
     * Simpan isian nilai Admin satu siswa (menu Transkrip Nilai → Edit Nilai).
     * @param  array<int, array{mata_pelajaran_id:int, kunci:string, nilai:?float}>  $isian
     * @return array{disimpan:int, dihapus:int, dilewati:int}|null null bila siswa tidak ada di sekolah ini
     */
    public function simpanIsian(string $sekolahId, string $pesertaDidikId, array $isian): ?array
    {
        $t = $this->untukSiswa([$pesertaDidikId], $sekolahId)[$pesertaDidikId] ?? null;
        return $t ? $this->terapkanIsian($sekolahId, $pesertaDidikId, $t, $isian) : null;
    }

    /**
     * Data template impor Excel satu kolom transkrip (mis. "11-1") untuk siswa satu rombel.
     * Mapel = yang dijadwalkan/bernilai di kolom itu; bila kosong (semester belum berjalan) → mapel tingkat yang sama;
     * bila masih kosong → semua mapel siswa. Nilai awal = nilai yang tampil di transkrip sekarang.
     * @return array{mapel: array<int, array{mata_pelajaran_id:int, nama:string}>, siswa: array<int, array>}
     */
    public function dataTemplate(array $pesertaDidikIds, string $sekolahId, string $kunci): array
    {
        $data = $this->untukSiswa($pesertaDidikIds, $sekolahId);
        $semua = collect($data)->flatMap(fn ($t) => $t['mapel'])->keyBy('mata_pelajaran_id');
        $punya = fn ($m, callable $cek) => collect(array_keys($m['diharapkan'] + $m['rapor'] + $m['manual']))->contains($cek);
        $tingkat = strtok($kunci, '-') . '-';
        $pilih = collect($data)->flatMap(fn ($t) => $t['mapel'])
            ->filter(fn ($m) => $punya($m, fn ($k) => $k === $kunci))->pluck('mata_pelajaran_id')->unique();
        if ($pilih->isEmpty()) {
            $pilih = collect($data)->flatMap(fn ($t) => $t['mapel'])
                ->filter(fn ($m) => $punya($m, fn ($k) => str_starts_with($k, $tingkat)))->pluck('mata_pelajaran_id')->unique();
        }
        if ($pilih->isEmpty()) {
            $pilih = $semua->keys();
        }
        $mapel = $semua->only($pilih->all())
            ->sortBy(fn ($m) => sprintf('%05d-%05d-%s', $m['kelompok_id'], $m['no_urut'], $m['nama']))
            ->map(fn ($m) => ['mata_pelajaran_id' => $m['mata_pelajaran_id'], 'nama' => $m['nama']])
            ->values()->all();

        $siswa = [];
        foreach ($data as $pdId => $t) {
            $nilai = [];
            foreach ($t['mapel'] as $m) {
                $nilai[$m['mata_pelajaran_id']] = $m['manual'][$kunci] ?? $m['rapor'][$kunci] ?? null;
            }
            $siswa[] = ['peserta_didik_id' => $pdId, 'nisn' => $t['siswa']->nisn, 'nama' => $t['siswa']->nama, 'nilai' => $nilai];
        }
        return ['mapel' => $mapel, 'siswa' => $siswa];
    }

    /**
     * Impor isian dari template Excel (baris mentah dari Excel::toArray, tanpa header khusus).
     * Baris 3 (indeks 2): A = "TRANSKRIP|<kunci>", D.. = mata_pelajaran_id. Baris 5 dst: A = peserta_didik_id.
     * Hanya siswa di $pesertaDidikIds (anggota rombel terpilih) yang diproses.
     * @return array{disimpan:int, dihapus:int, dilewati:int, kesalahan: string[]}
     */
    public function imporTemplate(array $baris, array $pesertaDidikIds, string $sekolahId): array
    {
        $penanda = (string) ($baris[2][0] ?? '');
        if (!str_starts_with($penanda, 'TRANSKRIP|')) {
            return ['disimpan' => 0, 'dihapus' => 0, 'dilewati' => 0, 'kesalahan' => ['Berkas bukan template Transkrip Nilai. Unduh template dari halaman ini lalu isi.']];
        }
        $kunci = substr($penanda, strlen('TRANSKRIP|'));
        $kolomMapel = [];
        foreach (array_slice($baris[2], 3, null, true) as $i => $id) {
            if (is_numeric($id)) {
                $kolomMapel[$i] = (int) $id;
            }
        }
        $namaMapel = $baris[3] ?? [];
        $hasil = ['disimpan' => 0, 'dihapus' => 0, 'dilewati' => 0, 'kesalahan' => []];
        $isianPerSiswa = [];
        foreach (array_slice($baris, 4, null, true) as $no => $b) {
            $pdId = trim((string) ($b[0] ?? ''));
            if ($pdId === '' || !in_array($pdId, $pesertaDidikIds, true)) {
                continue;
            }
            foreach ($kolomMapel as $i => $mapelId) {
                $isi = $b[$i] ?? null;
                $isi = is_string($isi) ? str_replace(',', '.', trim($isi)) : $isi;
                if ($isi !== null && $isi !== '' && (!is_numeric($isi) || $isi < 0 || $isi > 100)) {
                    $hasil['kesalahan'][] = 'Baris ' . ($no + 1) . ' (' . ($b[2] ?? '') . '), ' . ($namaMapel[$i] ?? 'mapel') . ": nilai \"{$isi}\" harus angka 0–100.";
                    continue;
                }
                $isianPerSiswa[$pdId][] = ['mata_pelajaran_id' => $mapelId, 'kunci' => $kunci, 'nilai' => ($isi === null || $isi === '') ? null : (float) $isi];
            }
        }
        if (!$isianPerSiswa) {
            return $hasil;
        }
        $data = $this->untukSiswa(array_keys($isianPerSiswa), $sekolahId);
        foreach ($isianPerSiswa as $pdId => $isian) {
            if (!isset($data[$pdId])) {
                continue;
            }
            foreach ($this->terapkanIsian($sekolahId, $pdId, $data[$pdId], $isian) as $k => $v) {
                $hasil[$k] += $v;
            }
        }
        return $hasil;
    }

    /**
     * Isian kosong atau sama dengan nilai rapor → baris isian dihapus (transkrip kembali memakai nilai rapor).
     * Mapel di luar daftar siswa / kolom di luar rentang transkrip → dilewati.
     */
    private function terapkanIsian(string $sekolahId, string $pesertaDidikId, array $t, array $isian): array
    {
        $mapel = collect($t['mapel'])->keyBy('mata_pelajaran_id');
        $kolom = array_column($t['kolom'], 'kunci');
        $hasil = ['disimpan' => 0, 'dihapus' => 0, 'dilewati' => 0];
        foreach ($isian as $i) {
            $m = $mapel->get((int) $i['mata_pelajaran_id']);
            if (!$m || !in_array($i['kunci'], $kolom, true)) {
                if ($i['nilai'] !== null) {
                    $hasil['dilewati']++;
                }
                continue;
            }
            [$tingkat, $semester] = array_map('intval', explode('-', $i['kunci']));
            $kunciBaris = ['peserta_didik_id' => $pesertaDidikId, 'mata_pelajaran_id' => $m['mata_pelajaran_id'], 'tingkat' => $tingkat, 'semester' => $semester];
            $rapor = $m['rapor'][$i['kunci']] ?? null;
            $nilai = $i['nilai'] === null ? null : round((float) $i['nilai'], 2);
            if ($nilai === null || ($rapor !== null && abs($nilai - $rapor) < 0.005)) {
                $hasil['dihapus'] += TranskripNilaiManual::where($kunciBaris)->delete();
                continue;
            }
            if (($m['manual'][$i['kunci']] ?? null) !== null && abs($m['manual'][$i['kunci']] - $nilai) < 0.005) {
                continue; // tidak berubah
            }
            TranskripNilaiManual::updateOrCreate($kunciBaris, [
                'sekolah_id' => $sekolahId,
                'nilai' => $nilai,
                'nama_mata_pelajaran' => $m['nama'],
                'kelompok_id' => $m['kelompok_id'],
                'no_urut' => $m['no_urut'],
            ]);
            $hasil['disimpan']++;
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
        $f4 = $this->setelan($sekolahId)['kertas'] === 'F4';
        // Pas foto (Pengaturan Umum → Pas Foto di Transkrip): null = mati; isi = ukuran & letak siap pakai.
        $foto = FotoSiswa::tataTranskrip($sekolahId, $f4 ? 185 : 180);
        if ($foto) {
            $foto['path'] = FotoSiswa::pathCetak($t['siswa']);
        }
        $pdf = PDF::loadView('cetak.transkrip_nilai', ['t' => $t, 'kop' => $kop, 'foto' => $foto], [], [
            'format' => $f4 ? [215, 330] : 'A4', // F4/folio 215 × 330 mm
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

    /**
     * @return array{siswa, kolom, kelompok, mapel, jumlah_mapel, jumlah, rata_rata, kelas_terakhir, program_keahlian, tahun_masuk}
     *  kelompok = mapel yang punya nilai (PDF/Excel); mapel = semua mapel siswa beserta rapor/manual/diharapkan (isian).
     */
    private function susun(PesertaDidik $pd, Collection $baris, Collection $diharapkan, Collection $manual, Collection $rombel): array
    {
        // Rombel Merdeka → kompetensi 4, K13 → kompetensi 1 (sama dengan Rapor Akademik).
        $baris = $baris->filter(fn ($b) => (int) $b->kompetensi_id === (merdeka($b->nama_kurikulum) ? 4 : 1));

        $tingkat = $baris->pluck('tingkat')->merge($diharapkan->pluck('tingkat'))->merge($manual->pluck('tingkat'))
            ->merge($rombel->pluck('tingkat'))->map(fn ($t) => (int) $t)->filter();
        $dari = min(10, $tingkat->min() ?? 10);
        $sampai = max(12, $tingkat->max() ?? 12);
        $kolom = [];
        for ($t = $dari; $t <= $sampai; $t++) {
            foreach ([1, 2] as $smt) {
                $kolom[] = ['kunci' => $t . '-' . $smt, 'kelas' => self::labelKelas($t), 'semester' => $smt];
            }
        }
        $urutKolom = array_flip(array_column($kolom, 'kunci'));

        $mapel = [];
        $catat = function ($b) use (&$mapel) {
            $id = (int) $b->mata_pelajaran_id;
            $mapel[$id] ??= ['mata_pelajaran_id' => $id, 'rapor' => [], 'manual' => [], 'diharapkan' => []];
            $mapel[$id]['nama'] = $b->nama_mata_pelajaran ?: ($mapel[$id]['nama'] ?? '-');
            $mapel[$id]['kelompok_id'] = (int) $b->kelompok_id;
            $mapel[$id]['kelompok'] = $b->nama_kelompok ?: 'Lainnya';
            $mapel[$id]['no_urut'] = (int) $b->no_urut;
            return $id;
        };
        foreach ($manual as $b) { // salinan nama/kelompok isian dipakai hanya bila pembelajarannya sudah tidak ada
            $mapel[$catat($b)]['manual'][$b->tingkat . '-' . $b->semester_ke] = (float) $b->nilai;
        }
        foreach ($diharapkan as $b) {
            $mapel[$catat($b)]['diharapkan'][$b->tingkat . '-' . $b->semester_ke] = true;
        }
        foreach ($baris as $b) { // urut semester_id naik → semester terbaru menimpa
            $mapel[$catat($b)]['rapor'][$b->tingkat . '-' . $b->semester_ke] = (float) $b->nilai;
        }
        foreach ($mapel as &$m) {
            $m['nilai'] = $m['manual'] + $m['rapor']; // isian Admin menimpa nilai rapor
            uksort($m['nilai'], fn ($a, $b) => ($urutKolom[$a] ?? 99) <=> ($urutKolom[$b] ?? 99));
            $nilai = array_values($m['nilai']);
            $m['rata_rata'] = $nilai ? round(array_sum($nilai) / count($nilai), 2) : null;
        }
        unset($m);
        uasort($mapel, fn ($a, $b) => [$a['kelompok_id'], $a['no_urut'], $a['nama']] <=> [$b['kelompok_id'], $b['no_urut'], $b['nama']]);

        $kelompok = [];
        foreach ($mapel as $m) {
            if ($m['nilai']) {
                $kelompok[$m['kelompok']][] = $m;
            }
        }
        $rataMapel = array_filter(array_column($mapel, 'rata_rata'), fn ($v) => $v !== null);

        $terakhir = $rombel->last();
        $pertama = $rombel->first();
        return [
            'siswa' => $pd,
            'kolom' => $kolom,
            'kelompok' => $kelompok,
            'mapel' => array_values($mapel),
            'jumlah_mapel' => count($rataMapel),
            'jumlah' => round(array_sum($rataMapel), 2),
            'rata_rata' => $rataMapel ? round(array_sum($rataMapel) / count($rataMapel), 2) : null,
            'kelas_terakhir' => $terakhir?->nama,
            'program_keahlian' => $terakhir?->nama_jurusan_sp,
            'tahun_masuk' => $pertama ? $pertama->tahun_ajaran_id . '/' . ($pertama->tahun_ajaran_id + 1) : null,
        ];
    }

    /**
     * mata_pelajaran_id mapel agama → agama_id, dicocokkan dari nama mapel seperti helper filter_agama_siswa
     * ("Pendidikan Agama Islam dan Budi Pekerti" → Islam). Mapel bukan agama / tak dikenali tidak masuk peta.
     * @return array<int, int>
     */
    private function agamaMapel(array $mataPelajaranIds): array
    {
        if (!$mataPelajaranIds) {
            return [];
        }
        // Ejaan ref.agama & nama mapel tak selalu sama (Budha/Buddha, Khonghucu/Konghuchu) → bandingkan huruf saja,
        // toleransi selisih ≤ 2 huruf.
        $huruf = fn (string $s) => strtolower(preg_replace('/[^a-z]/i', '', $s));
        $agama = [];
        foreach (DB::table('ref.agama')->get(['agama_id', 'nama']) as $a) {
            $agama[$huruf(str_replace('Kepercayaan kpd ', '', $a->nama))] = (int) $a->agama_id;
        }
        $peta = [];
        $mapel = DB::table('ref.mata_pelajaran')->whereIn('mata_pelajaran_id', $mataPelajaranIds)
            ->where(fn ($q) => $q->where('nama', 'ilike', '%Agama%')->orWhere('nama', 'ilike', '%Kepercayaan%'))
            ->get(['mata_pelajaran_id', 'nama']);
        foreach ($mapel as $m) {
            $nama = $huruf(str_ireplace(['Pendidikan Agama', 'dan Budi Pekerti', 'Pendidikan Kepercayaan terhadap'], '', $m->nama));
            $cocok = null;
            $jarak = 3;
            foreach ($agama as $namaAgama => $id) {
                $d = levenshtein($nama, $namaAgama);
                if ($d < $jarak) {
                    [$cocok, $jarak] = [$id, $d];
                }
            }
            if ($cocok !== null) {
                $peta[(int) $m->mata_pelajaran_id] = $cocok;
            }
        }
        return $peta;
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
