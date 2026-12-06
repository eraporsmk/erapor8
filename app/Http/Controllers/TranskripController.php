<?php

namespace App\Http\Controllers;

use App\Exports\TranskripNilaiExport;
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
 * Endpoint API (auth:sanctum) hanya untuk Administrator periode aktif; PDF/Excel mengikuti pola rute /cetak & /downloads.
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
        $ada = RombonganBelajar::where('sekolah_id', $sekolahId)->where('jenis_rombel', 1)->distinct()->pluck('semester_id');
        return response()->json([
            'semester' => Semester::whereIn('semester_id', $ada)->orderByDesc('semester_id')->get(['semester_id', 'nama']),
            'setelan' => $this->transkrip->setelan($sekolahId),
        ]);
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
