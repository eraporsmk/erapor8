<?php

namespace App\Http\Controllers;

use App\Models\Ptk;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Models\TtdGuru;
use App\Services\TandaTanganGuru;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use PDF;

/**
 * Tanda tangan wali kelas untuk rapor.
 * - Guru mengatur miliknya sendiri (menu Wali Kelas → Tanda Tangan).
 * - Admin periode aktif mengatur milik guru mana pun di sekolahnya (Pengaturan → Tanda Tangan Wali Kelas).
 */
class TtdGuruController extends Controller
{
    public function __construct(private readonly TandaTanganGuru $ttd) {}

    /** GET api/ttd-guru?guru_id= (kosong = guru yang login) */
    public function index(): JsonResponse
    {
        $guru = $this->guruSasaran();
        if ($guru instanceof JsonResponse) {
            return $guru;
        }
        return response()->json([
            'aturan' => TandaTanganGuru::aturan(),
            'guru' => [
                'guru_id' => $guru->guru_id,
                'nama' => $guru->nama_lengkap,
                'nip' => $guru->nip,
            ],
            'ttd' => $this->ttd->data(TtdGuru::where('guru_id', $guru->guru_id)->first()),
        ]);
    }

    /** POST api/ttd-guru/unggah (guru_id, berkas) */
    public function unggah(): JsonResponse
    {
        $guru = $this->guruSasaran();
        if ($guru instanceof JsonResponse) {
            return $guru;
        }
        request()->validate(
            ['berkas' => 'required|file|image|max:10240'],
            [
                'berkas.required' => 'Pilih berkas gambar tanda tangan.',
                'berkas.image' => 'Berkas harus berupa gambar (JPG/PNG).',
                'berkas.max' => 'Ukuran gambar maksimal 10 MB.',
            ]
        );
        $hasil = $this->ttd->simpan($guru->guru_id, $guru->sekolah_id ?? request()->user()->sekolah_id, request()->file('berkas')->get());
        if (!$hasil) {
            return $this->pesan('error', 'Gagal!', 'Goresan tanda tangan tidak terbaca. Gunakan foto tanda tangan bertinta gelap di kertas polos.', 422);
        }
        Log::info('TTD guru diunggah', ['guru_id' => $guru->guru_id, 'oleh' => request()->user()->user_id]);
        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Tanda tangan tersimpan. Ukuran & posisi kembali ke bawaan.',
            'ttd' => $this->ttd->data($hasil),
        ]);
    }

    /** POST api/ttd-guru/setelan (guru_id, tinggi, geser_x, geser_y) */
    public function setelan(): JsonResponse
    {
        $guru = $this->guruSasaran();
        if ($guru instanceof JsonResponse) {
            return $guru;
        }
        $ttd = TtdGuru::where('guru_id', $guru->guru_id)->first();
        if (!$ttd) {
            return $this->pesan('error', 'Gagal!', 'Unggah tanda tangan terlebih dahulu.', 422);
        }
        $this->ttd->setelan($ttd, request()->tinggi, request()->geser_x, request()->geser_y);
        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Ukuran & posisi tanda tangan tersimpan.',
            'ttd' => $this->ttd->data($ttd->fresh()),
        ]);
    }

    /** POST api/ttd-guru/hapus (guru_id) */
    public function hapus(): JsonResponse
    {
        $guru = $this->guruSasaran();
        if ($guru instanceof JsonResponse) {
            return $guru;
        }
        $ttd = TtdGuru::where('guru_id', $guru->guru_id)->first();
        if ($ttd) {
            $this->ttd->hapus($ttd);
            Log::info('TTD guru dihapus', ['guru_id' => $guru->guru_id, 'oleh' => request()->user()->user_id]);
        }
        return $this->pesan('success', 'Berhasil!', 'Tanda tangan dihapus. Rapor kembali memakai ruang kosong untuk tanda tangan basah.');
    }

    /** GET api/ttd-guru/pratinjau?guru_id= → PDF blok tanda tangan persis seperti di rapor */
    public function pratinjau()
    {
        $guru = $this->guruSasaran();
        if ($guru instanceof JsonResponse) {
            return $guru;
        }
        $ttd = TtdGuru::where('guru_id', $guru->guru_id)->first();
        $sekolahId = $guru->sekolah_id ?? request()->user()->sekolah_id;
        $pdf = PDF::loadView('cetak.blank', [], [], [
            'format' => 'A4',
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 15,
            'margin_bottom' => 15,
        ]);
        $pdf->getMpdf()->WriteHTML(view('cetak.ttd_pratinjau', [
            'pd' => (object) ['sekolah_id' => $sekolahId, 'semester_id' => Semester::where('periode_aktif', 1)->value('semester_id')],
            'guru' => $guru,
            'ttd_walas' => $ttd ? $this->ttd->cetakDari($ttd) : null,
            'tampil_di_rapor' => get_setting('ttd_walas_rapor', $sekolahId) !== '0',
        ]));
        return response($pdf->getMpdf()->Output('', 'S'), 200, ['Content-Type' => 'application/pdf']);
    }

    /** GET api/ttd-guru/semua — Admin: semua wali kelas rombel reguler semester aktif + tanda tangannya */
    public function semua(): JsonResponse
    {
        $semester = Semester::where('periode_aktif', 1)->first();
        if (!$this->admin($semester)) {
            return $this->pesan('error', 'Akses ditolak', 'Halaman ini khusus Administrator periode aktif.', 403);
        }
        $sekolahId = request()->user()->sekolah_id;
        $rombel = RombonganBelajar::with(['wali_kelas'])
            ->where('sekolah_id', $sekolahId)
            ->where('semester_id', $semester->semester_id)
            ->where('jenis_rombel', 1)
            ->whereNotNull('guru_id')
            ->orderBy('tingkat')->orderBy('nama')
            ->get(['rombongan_belajar_id', 'nama', 'tingkat', 'guru_id']);
        $ttd = TtdGuru::whereIn('guru_id', $rombel->pluck('guru_id')->unique()->values())->get()->keyBy('guru_id');
        return response()->json([
            'aturan' => TandaTanganGuru::aturan(),
            'tampil_di_rapor' => get_setting('ttd_walas_rapor', $sekolahId) !== '0',
            'data' => $rombel->map(fn ($r) => [
                'rombongan_belajar_id' => $r->rombongan_belajar_id,
                'rombel' => $r->nama,
                'guru_id' => $r->guru_id,
                'nama' => $r->wali_kelas?->nama_lengkap,
                'nip' => $r->wali_kelas?->nip,
                'ttd' => $this->ttd->data($ttd->get($r->guru_id)),
            ])->values(),
        ]);
    }

    /** Guru yang diatur: milik sendiri, atau (Admin periode aktif) guru di sekolah yang sama. */
    private function guruSasaran()
    {
        $user = request()->user();
        $guruId = request()->guru_id ?: $user->guru_id;
        if (!$guruId) {
            return $this->pesan('error', 'Gagal!', 'Akun ini tidak terhubung ke data guru.', 422);
        }
        $guru = Ptk::where('guru_id', $guruId)->first();
        if (!$guru) {
            return $this->pesan('error', 'Gagal!', 'Data guru tidak ditemukan.', 404);
        }
        if ($guruId === $user->guru_id) {
            return $guru;
        }
        if ($this->admin(Semester::where('periode_aktif', 1)->first()) && $guru->sekolah_id === $user->sekolah_id) {
            return $guru;
        }
        return $this->pesan('error', 'Akses ditolak', 'Anda hanya dapat mengatur tanda tangan Anda sendiri.', 403);
    }

    private function admin(?Semester $semester): bool
    {
        return $semester && (bool) request()->user()?->hasRole('admin', $semester->nama);
    }

    private function pesan(string $warna, string $judul, string $teks, int $status = 200): JsonResponse
    {
        return response()->json(['color' => $warna, 'title' => $judul, 'text' => $teks], $status);
    }
}
