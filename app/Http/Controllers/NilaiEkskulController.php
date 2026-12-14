<?php

namespace App\Http\Controllers;

use App\Models\Ekstrakurikuler;
use App\Models\NilaiEkstrakurikuler;
use App\Models\Semester;
use Illuminate\Support\Facades\DB;

/**
 * Penilaian → Nilai Ekskul (Semua Siswa): pembina menilai SEMUA anggota ekskul sekaligus, tanpa memilih kelas.
 * Halaman lama (Nilai Ekstrakurikuler, per kelas) tetap ada; keduanya menulis ke tabel nilai_ekstrakurikuler yang sama.
 * Hanya pembina ekskul itu (ekstrakurikuler.guru_id) atau Administrator yang boleh membaca / menyimpan.
 */
class NilaiEkskulController extends Controller
{
    /** Predikat sama dengan halaman lama (ReferensiController data=ekstrakurikuler). */
    private const PREDIKAT = [1 => 'Sangat Baik', 2 => 'Baik', 3 => 'Cukup', 4 => 'Kurang'];

    /** GET api/nilai-ekskul?semester_id= — daftar ekskul yang dibina pengguna (Administrator: semua). */
    public function index()
    {
        $semester = $this->semester();
        $admin = $this->admin($semester);
        $guru_id = request()->user()->guru_id;
        if (!$admin && !$guru_id) {
            return response()->json(['message' => 'Akun ini tidak terhubung dengan data guru.'], 403);
        }

        $ekskul = DB::table('ekstrakurikuler as e')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'e.rombongan_belajar_id')
            ->leftJoin('guru as g', 'g.guru_id', '=', 'e.guru_id')
            ->whereNull('e.deleted_at')->whereNull('r.deleted_at')
            ->where('e.semester_id', $semester->semester_id)
            ->when(!$admin, fn ($q) => $q->where('e.guru_id', $guru_id))
            ->selectRaw("e.ekstrakurikuler_id, e.rombongan_belajar_id, e.nama_ekskul, g.nama as pembina,
                (select count(*) from anggota_rombel ar join peserta_didik pd on pd.peserta_didik_id = ar.peserta_didik_id
                    where ar.rombongan_belajar_id = e.rombongan_belajar_id and ar.deleted_at is null and pd.deleted_at is null) as siswa,
                (select count(distinct ar.anggota_rombel_id) from anggota_rombel ar
                    join peserta_didik pd on pd.peserta_didik_id = ar.peserta_didik_id
                    join nilai_ekstrakurikuler n on n.anggota_rombel_id = ar.anggota_rombel_id
                        and n.ekstrakurikuler_id = e.ekstrakurikuler_id and n.deleted_at is null and n.nilai is not null
                    where ar.rombongan_belajar_id = e.rombongan_belajar_id and ar.deleted_at is null and pd.deleted_at is null) as dinilai")
            ->orderBy('e.nama_ekskul')
            ->get();

        return response()->json([
            'ekskul' => $ekskul,
            'predikat' => collect(self::PREDIKAT)->map(fn ($title, $value) => compact('value', 'title'))->values(),
        ]);
    }

    /** GET api/nilai-ekskul/siswa?ekstrakurikuler_id= — semua anggota ekskul + kelas reguler + nilai tersimpan. */
    public function siswa()
    {
        $semester = $this->semester();
        $ekskul = $this->ekskul($semester);
        if (!$ekskul instanceof Ekstrakurikuler) {
            return $ekskul;
        }

        $siswa = DB::table('anggota_rombel as ar')
            ->join('peserta_didik as pd', 'pd.peserta_didik_id', '=', 'ar.peserta_didik_id')
            ->where('ar.rombongan_belajar_id', $ekskul->rombongan_belajar_id)
            ->whereNull('ar.deleted_at')->whereNull('pd.deleted_at')
            ->selectRaw("ar.anggota_rombel_id, pd.peserta_didik_id, pd.nama, pd.nisn, pd.photo,
                (select string_agg(r.nama, ', ' order by r.tingkat, r.nama) from anggota_rombel a2
                    join rombongan_belajar r on r.rombongan_belajar_id = a2.rombongan_belajar_id
                    where a2.peserta_didik_id = pd.peserta_didik_id and a2.deleted_at is null and r.deleted_at is null
                      and r.jenis_rombel = 1 and r.semester_id = ?) as kelas,
                (select min(r.tingkat) from anggota_rombel a2
                    join rombongan_belajar r on r.rombongan_belajar_id = a2.rombongan_belajar_id
                    where a2.peserta_didik_id = pd.peserta_didik_id and a2.deleted_at is null and r.deleted_at is null
                      and r.jenis_rombel = 1 and r.semester_id = ?) as tingkat,
                n.nilai, n.deskripsi_ekskul", [$semester->semester_id, $semester->semester_id])
            ->leftJoinSub(
                DB::table('nilai_ekstrakurikuler')
                    ->where('ekstrakurikuler_id', $ekskul->ekstrakurikuler_id)->whereNull('deleted_at')
                    ->selectRaw('distinct on (anggota_rombel_id) anggota_rombel_id, nilai, deskripsi_ekskul')
                    ->orderBy('anggota_rombel_id')->orderByDesc('updated_at'),
                'n', 'n.anggota_rombel_id', '=', 'ar.anggota_rombel_id')
            ->get()
            ->map(function ($s) {
                $s->photo = $s->photo ? "/storage/{$s->photo}" : '/images/avatars/blank-profile.png';
                return $s;
            })
            ->sortBy(fn ($s) => [$s->kelas === null ? 1 : 0, (int) $s->tingkat, $s->kelas, mb_strtolower($s->nama)])
            ->values();

        return response()->json([
            'ekskul' => $ekskul->only(['ekstrakurikuler_id', 'rombongan_belajar_id', 'nama_ekskul']),
            'siswa' => $siswa,
        ]);
    }

    /**
     * POST api/nilai-ekskul/simpan {semester_id, ekstrakurikuler_id, nilai: {anggota_rombel_id: 1-4|null}, deskripsi: {...}}
     * Hanya baris yang dikirim yang diubah. Predikat kosong = nilai siswa itu dihapus.
     */
    public function simpan()
    {
        $semester = $this->semester();
        $ekskul = $this->ekskul($semester);
        if (!$ekskul instanceof Ekstrakurikuler) {
            return $ekskul;
        }
        $nilai = (array) request()->input('nilai', []);
        $deskripsi = (array) request()->input('deskripsi', []);
        $anggota = DB::table('anggota_rombel')
            ->where('rombongan_belajar_id', $ekskul->rombongan_belajar_id)->whereNull('deleted_at')
            ->whereIn('anggota_rombel_id', array_keys($nilai))
            ->pluck('anggota_rombel_id')->all();
        $asing = array_diff(array_keys($nilai), $anggota);
        if ($asing) {
            return response()->json(['message' => count($asing).' siswa bukan anggota '.$ekskul->nama_ekskul.'. Muat ulang halaman.'], 422);
        }
        foreach ($nilai as $n) {
            if ($n !== null && $n !== '' && !array_key_exists((int) $n, self::PREDIKAT)) {
                return response()->json(['message' => 'Predikat tidak dikenal.'], 422);
            }
        }

        $disimpan = 0;
        $dihapus = 0;
        DB::transaction(function () use ($nilai, $deskripsi, $ekskul, &$disimpan, &$dihapus) {
            foreach ($nilai as $anggota_rombel_id => $n) {
                $lama = NilaiEkstrakurikuler::where('anggota_rombel_id', $anggota_rombel_id)
                    ->where('ekstrakurikuler_id', $ekskul->ekstrakurikuler_id);
                if ($n === null || $n === '') {
                    $dihapus += $lama->delete();
                    continue;
                }
                $isi = [
                    'nilai' => (int) $n,
                    'deskripsi_ekskul' => trim((string) ($deskripsi[$anggota_rombel_id] ?? '')) ?: null,
                    'last_sync' => now(),
                ];
                if (!(clone $lama)->update($isi)) {
                    NilaiEkstrakurikuler::create($isi + [
                        'anggota_rombel_id' => $anggota_rombel_id,
                        'ekstrakurikuler_id' => $ekskul->ekstrakurikuler_id,
                        'sekolah_id' => $ekskul->sekolah_id,
                    ]);
                }
                $disimpan++;
            }
        });

        $teks = [];
        if ($disimpan) {
            $teks[] = "{$disimpan} nilai disimpan";
        }
        if ($dihapus) {
            $teks[] = "{$dihapus} nilai dihapus";
        }

        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Nilai '.$ekskul->nama_ekskul.': '.($teks ? implode(', ', $teks) : 'tidak ada perubahan').'.',
        ]);
    }

    private function semester(): Semester
    {
        return Semester::find(request()->semester_id) ?? Semester::where('periode_aktif', 1)->orderByDesc('semester_id')->firstOrFail();
    }

    private function admin(Semester $semester): bool
    {
        return (bool) request()->user()?->hasRole('admin', $semester->nama);
    }

    /** Ekskul yang diminta, bila pengguna pembinanya (atau Administrator). Selain itu jawaban 403/404. */
    private function ekskul(Semester $semester)
    {
        $ekskul = Ekstrakurikuler::where('semester_id', $semester->semester_id)->find(request()->ekstrakurikuler_id);
        if (!$ekskul) {
            return response()->json(['message' => 'Ekstrakurikuler tidak ditemukan di semester ini.'], 404);
        }
        $guru_id = request()->user()->guru_id;
        if (!$this->admin($semester) && (!$guru_id || $ekskul->guru_id !== $guru_id)) {
            return response()->json(['message' => 'Anda bukan pembina ekstrakurikuler ini.'], 403);
        }

        return $ekskul;
    }
}
