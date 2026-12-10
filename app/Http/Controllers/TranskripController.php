<?php

namespace App\Http\Controllers;

use App\Exports\TranskripNilaiExport;
use App\Exports\TranskripTemplateExport;
use App\Imports\TranskripNilaiImport;
use App\Models\PesertaDidik;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Models\Setting;
use App\Services\TranskripNilai;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Transkrip Nilai (menu Admin): pilih Tahun Pelajaran → Rombel → siswa (aktif maupun alumni), cetak PDF per siswa
 * (dirakit ZIP di browser untuk satu kelas) & unduh Excel per siswa / per kelas. Data: App\Services\TranskripNilai.
 * Endpoint API (auth:sanctum) hanya untuk Administrator periode aktif, kecuali walas() (Wali Kelas: siswa rombelnya
 * sendiri, PDF saja); PDF/Excel mengikuti pola rute /cetak & /downloads.
 */
class TranskripController extends Controller
{
    public function __construct(private readonly TranskripNilai $transkrip) {}

    /** Daftar tahun pelajaran yang punya rombel + setelan transkrip. */
    public function index()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $sekolahId = request()->user()->sekolah_id;
        // tingkat tertinggi per semester → mode "Khusus Kelas XII" hanya menampilkan semester yang punya rombel XII/XIII
        $tingkatMaks = RombonganBelajar::where('sekolah_id', $sekolahId)->where('jenis_rombel', 1)
            ->groupBy('semester_id')->selectRaw('semester_id, MAX(tingkat) as tingkat')->pluck('tingkat', 'semester_id');
        $semester = Semester::whereIn('semester_id', $tingkatMaks->keys())->orderByDesc('semester_id')->get(['semester_id', 'nama'])
            ->map(fn ($s) => ['semester_id' => $s->semester_id, 'nama' => $s->nama, 'ada_xii' => (int) $tingkatMaks[$s->semester_id] >= 12]);
        return response()->json([
            'semester' => $semester,
            'setelan' => $this->transkrip->setelan($sekolahId),
        ]);
    }

    /** GET /api/transkrip/nilai?peserta_didik_id= — isi tabel Edit Nilai (nilai rapor + isian Admin per kolom). */
    public function nilai()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $sekolahId = request()->user()->sekolah_id;
        $pdId = (string) request()->peserta_didik_id;
        $t = $this->siswaSekolah($pdId, $sekolahId) ? ($this->transkrip->untukSiswa([$pdId], $sekolahId)[$pdId] ?? null) : null;
        if (!$t) {
            return response()->json(['color' => 'error', 'title' => 'Gagal!', 'text' => 'Peserta didik tidak ditemukan.'], 404);
        }
        return response()->json([
            'nama' => $t['siswa']->nama,
            'kolom' => $t['kolom'],
            'mapel' => collect($t['mapel'])->map(fn ($m) => collect($m)->only(['mata_pelajaran_id', 'nama', 'kelompok', 'rapor', 'manual', 'diharapkan']))->values(),
        ]);
    }

    /** POST /api/transkrip/nilai — simpan isian Admin satu siswa (kosong / sama dengan rapor = pakai nilai rapor). */
    public function simpan_nilai()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $data = request()->validate([
            'peserta_didik_id' => ['required', 'string'],
            'nilai' => ['present', 'array'],
            'nilai.*.mata_pelajaran_id' => ['required', 'integer'],
            'nilai.*.kunci' => ['required', 'string', 'regex:/^\d{1,2}-[12]$/'],
            'nilai.*.nilai' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [
            'nilai.*.nilai.numeric' => 'Nilai harus berupa angka.',
            'nilai.*.nilai.min' => 'Nilai paling kecil 0.',
            'nilai.*.nilai.max' => 'Nilai paling besar 100.',
        ]);
        $sekolahId = request()->user()->sekolah_id;
        $hasil = $this->siswaSekolah($data['peserta_didik_id'], $sekolahId)
            ? $this->transkrip->simpanIsian($sekolahId, $data['peserta_didik_id'], array_map(fn ($i) => [
                'mata_pelajaran_id' => (int) $i['mata_pelajaran_id'],
                'kunci' => $i['kunci'],
                'nilai' => isset($i['nilai']) && $i['nilai'] !== '' ? (float) $i['nilai'] : null,
            ], $data['nilai']))
            : null;
        if ($hasil === null) {
            return response()->json(['color' => 'error', 'title' => 'Gagal!', 'text' => 'Peserta didik tidak ditemukan.'], 404);
        }
        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => "Nilai transkrip disimpan ({$hasil['disimpan']} isian baru/diubah, {$hasil['dihapus']} kembali ke nilai rapor).",
        ]);
    }

    /** POST /api/transkrip/impor — unggah template Excel satu rombel. */
    public function impor()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        request()->validate([
            'rombongan_belajar_id' => ['required', 'string'],
            'berkas' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
        ], [
            'berkas.required' => 'Pilih berkas template Excel.',
            'berkas.mimes' => 'Berkas harus Excel (.xlsx).',
            'berkas.max' => 'Berkas maksimal 5 MB.',
        ]);
        $sekolahId = request()->user()->sekolah_id;
        $rombel = RombonganBelajar::where('sekolah_id', $sekolahId)->find(request()->rombongan_belajar_id);
        if (!$rombel) {
            return response()->json(['color' => 'error', 'title' => 'Gagal!', 'text' => 'Rombongan belajar tidak ditemukan.'], 404);
        }
        $baris = Excel::toArray(new TranskripNilaiImport(), request()->file('berkas'))[0] ?? [];
        $hasil = $this->transkrip->imporTemplate($baris, $this->idAnggota($rombel->rombongan_belajar_id), $sekolahId);
        $berhasil = !$hasil['kesalahan'] || $hasil['disimpan'] || $hasil['dihapus'];
        return response()->json([
            'color' => $hasil['kesalahan'] ? 'warning' : 'success',
            'title' => $berhasil ? 'Impor selesai' : 'Gagal!',
            'text' => "{$hasil['disimpan']} nilai disimpan/diubah, {$hasil['dihapus']} kembali ke nilai rapor"
                . ($hasil['dilewati'] ? ", {$hasil['dilewati']} dilewati (mapel bukan milik siswa)" : '') . '.',
            'kesalahan' => array_slice($hasil['kesalahan'], 0, 50),
        ]);
    }

    /** GET /downloads/transkrip-nilai-template/{sekolah_id}/{rombongan_belajar_id}/{kunci} — kunci mis. "11-1". */
    public function template(string $sekolah_id, string $rombongan_belajar_id, string $kunci)
    {
        abort_unless(preg_match('/^\d{1,2}-[12]$/', $kunci), 404);
        $rombel = RombonganBelajar::where('sekolah_id', $sekolah_id)->findOrFail($rombongan_belajar_id);
        $pdIds = PesertaDidik::whereIn('peserta_didik_id', $this->idAnggota($rombel->rombongan_belajar_id))
            ->orderByRaw('LOWER(nama)')->pluck('peserta_didik_id')->all();
        [$tingkat, $semester] = explode('-', $kunci);
        $label = 'Kelas ' . TranskripNilai::labelKelas((int) $tingkat) . ' Semester ' . $semester;
        $judul = "Template Nilai Transkrip - {$rombel->nama} - {$label}";
        return Excel::download(
            new TranskripTemplateExport($this->transkrip->dataTemplate($pdIds, $sekolah_id, $kunci), $kunci, $judul),
            clean($judul) . '.xlsx'
        );
    }

    private function siswaSekolah(string $pesertaDidikId, string $sekolahId): bool
    {
        return DB::table('anggota_rombel')->where('peserta_didik_id', $pesertaDidikId)->where('sekolah_id', $sekolahId)
            ->whereNull('deleted_at')->exists();
    }

    public function rombel()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        return response()->json(RombonganBelajar::where('sekolah_id', request()->user()->sekolah_id)
            ->where('semester_id', request()->semester_id)
            ->where('jenis_rombel', 1)
            ->orderByDesc('tingkat')->orderBy('nama')
            ->get(['rombongan_belajar_id', 'nama', 'tingkat']));
    }

    public function siswa()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $rombel = RombonganBelajar::where('sekolah_id', request()->user()->sekolah_id)
            ->find(request()->rombongan_belajar_id);
        if (!$rombel) {
            return response()->json(['siswa' => [], 'nama_rombel' => null]);
        }
        $siswa = PesertaDidik::whereIn('peserta_didik_id', $this->idAnggota($rombel->rombongan_belajar_id))
            ->orderByRaw('LOWER(nama)')
            ->get(['peserta_didik_id', 'nama', 'nisn', 'no_induk', 'photo'])
            ->map(fn ($pd) => $pd->only(['peserta_didik_id', 'nama', 'nisn', 'no_induk', 'photo']));
        return response()->json(['siswa' => $siswa, 'nama_rombel' => $rombel->nama]);
    }

    /**
     * GET /api/transkrip/walas?semester_id= — Wali Kelas: rombel reguler yang ia walikan di semester itu + anggotanya,
     * untuk unduh PDF transkrip (tanpa Excel / edit nilai). Rombel dicari dari guru_id akun yang login, bukan dari
     * isian klien, jadi wali kelas hanya mendapat siswanya sendiri.
     */
    public function walas()
    {
        $user = request()->user();
        $rombel = $user->guru_id ? RombonganBelajar::where('sekolah_id', $user->sekolah_id)
            ->where('guru_id', $user->guru_id)
            ->where('semester_id', request()->semester_id)
            ->where('jenis_rombel', 1)
            ->first(['rombongan_belajar_id', 'nama', 'tingkat']) : null;
        if (!$rombel) {
            return response()->json(['rombel' => null, 'siswa' => []]);
        }
        $siswa = PesertaDidik::whereIn('peserta_didik_id', $this->idAnggota($rombel->rombongan_belajar_id))
            ->orderByRaw('LOWER(nama)')
            ->get(['peserta_didik_id', 'nama', 'nisn', 'no_induk', 'photo'])
            ->map(fn ($pd) => $pd->only(['peserta_didik_id', 'nama', 'nisn', 'no_induk', 'photo']));
        return response()->json(['rombel' => $rombel->only(['rombongan_belajar_id', 'nama', 'tingkat']), 'siswa' => $siswa]);
    }

    public function simpan_setelan()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $data = request()->validate([
            'nomor' => ['nullable', 'string', 'max:100'],
            'tanggal' => ['nullable', 'date'],
            'desimal' => ['required', 'in:0,2'],
            'kertas' => ['required', 'in:A4,F4'],
        ], [
            'nomor.max' => 'Format nomor maksimal 100 karakter.',
            'tanggal.date' => 'Tanggal transkrip tidak valid.',
        ]);
        $sekolahId = request()->user()->sekolah_id;
        $kunciSetelan = ['nomor' => 'transkrip_nomor', 'tanggal' => 'transkrip_tanggal', 'desimal' => 'transkrip_desimal', 'kertas' => 'transkrip_kertas'];
        foreach ($kunciSetelan as $isian => $kunci) {
            $nilai = $data[$isian] ?? null;
            if ($nilai === null || $nilai === '') {
                Setting::where('key', $kunci)->where('sekolah_id', $sekolahId)->delete();
                continue;
            }
            Setting::updateOrCreate(['key' => $kunci, 'sekolah_id' => $sekolahId], ['value' => (string) $nilai]);
        }
        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Pengaturan transkrip disimpan.',
            'setelan' => $this->transkrip->setelan($sekolahId),
        ]);
    }

    /** GET /cetak/transkrip-nilai/{peserta_didik_id}/{sekolah_id} */
    public function pdf(string $peserta_didik_id, string $sekolah_id)
    {
        $pdf = $this->transkrip->pdf($peserta_didik_id, $sekolah_id);
        abort_unless($pdf, 404, 'Peserta didik tidak ditemukan.');
        $nama = DB::table('peserta_didik')->where('peserta_didik_id', $peserta_didik_id)->value('nama');
        return $pdf->stream(clean('TRANSKRIP ' . strtoupper((string) $nama)) . '.pdf');
    }

    /** GET /downloads/transkrip-nilai/{sekolah_id}/{rombongan_belajar_id} — Excel satu kelas. */
    public function excel_rombel(string $sekolah_id, string $rombongan_belajar_id)
    {
        $rombel = RombonganBelajar::where('sekolah_id', $sekolah_id)->findOrFail($rombongan_belajar_id);
        $pdIds = PesertaDidik::whereIn('peserta_didik_id', $this->idAnggota($rombel->rombongan_belajar_id))
            ->orderByRaw('LOWER(nama)')
            ->pluck('peserta_didik_id')->all();
        $judul = 'Transkrip Nilai - ' . $rombel->nama;
        return Excel::download(new TranskripNilaiExport($this->transkrip, $pdIds, $sekolah_id, $judul), clean($judul) . '.xlsx');
    }

    /** GET /downloads/transkrip-nilai-siswa/{sekolah_id}/{peserta_didik_id} — Excel satu siswa. */
    public function excel_siswa(string $sekolah_id, string $peserta_didik_id)
    {
        $nama = DB::table('peserta_didik')->where('peserta_didik_id', $peserta_didik_id)->value('nama');
        abort_unless($nama, 404, 'Peserta didik tidak ditemukan.');
        $judul = 'Transkrip Nilai - ' . strtoupper($nama);
        return Excel::download(new TranskripNilaiExport($this->transkrip, [$peserta_didik_id], $sekolah_id, $judul), clean($judul) . '.xlsx');
    }

    /** peserta_didik_id anggota rombel (tanpa anggota yang dihapus). */
    private function idAnggota(string $rombonganBelajarId): array
    {
        return DB::table('anggota_rombel')
            ->where('rombongan_belajar_id', $rombonganBelajarId)
            ->whereNull('deleted_at')
            ->pluck('peserta_didik_id')->all();
    }

    private function bukanAdmin()
    {
        $semester = Semester::where('periode_aktif', 1)->first();
        if ($semester && request()->user()?->hasRole('admin', $semester->nama)) {
            return null;
        }
        return response()->json([
            'color' => 'error',
            'title' => 'Gagal!',
            'text' => 'Menu Transkrip Nilai hanya untuk Administrator.',
        ], 403);
    }
}
