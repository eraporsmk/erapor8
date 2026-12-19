<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use App\Models\RombonganBelajar;
use App\Models\Pembelajaran;
use App\Models\PesertaDidik;
use App\Models\AnggotaRombel;
use App\Models\Kelompok;
use App\Models\Ptk;
use App\Models\AnggotaAktPd;
use App\Models\NilaiAkhir;
use App\Models\NilaiSumatif;
use App\Models\Semester;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class RombelController extends Controller
{
    public function index(){
        $data = RombonganBelajar::where($this->kondisi())->with([
            'wali_kelas' => function($query){
                $query->select('guru_id', 'nama', 'email', 'gelar_depan', 'gelar_belakang', 'photo');
            },
            'jurusan_sp' => function($query){
                $query->select('jurusan_sp_id', 'nama_jurusan_sp');
            },
            'kurikulum' => function($query){
                $query->select('kurikulum_id', 'nama_kurikulum');
            },
        ])
        ->orderBy(request()->sortby, request()->sortbydesc)
        ->orderBy('nama')
        ->when(request()->q, function($query){
            $query->where('nama', 'ILIKE', '%' . request()->q . '%');
            $query->where($this->kondisi());
            $query->orWhereHas('wali_kelas', function($query){
                $query->where('nama', 'ILIKE', '%' . request()->q . '%');
            });
            $query->where($this->kondisi());
            $query->orWhereHas('jurusan_sp', function($query){
                $query->where('nama_jurusan_sp', 'ILIKE', '%' . request()->q . '%');
            });
            $query->where($this->kondisi());
            $query->orWhereHas('kurikulum', function($query){
                $query->where('nama_kurikulum', 'ILIKE', '%' . request()->q . '%');
            });
            $query->where($this->kondisi());
        })->paginate(request()->per_page);
        return response()->json(['status' => 'success', 'data' => $data]);
    }
    private function kondisi(){
        return function($query){
            $query->where('jenis_rombel', request()->jenis_rombel);
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
        };
    }
    public function pembelajaran(){
        $rombel = RombonganBelajar::find(request()->rombongan_belajar_id);
        $merdeka = Str::of($rombel->kurikulum->nama_kurikulum)->contains('Merdeka');
        if($merdeka){
            $kurikulum = 2022;
        } else {
            $kurikulum = 2017;
        }
        $data = Pembelajaran::with(['guru', 'pengajar', 'pengajarTambahan:guru.guru_id'])->where(function($query){
            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
        })->orderBy('kelompok_id')->orderBy('no_urut')->orderBy('mata_pelajaran_id')->get();
        foreach ($data as $item) {
            $item->multi_pengajar = (string) $item->mata_pelajaran_id === Pembelajaran::MAPEL_PKL;
            if ($item->multi_pengajar) {
                $item->guru_pengajar_ids = array_values(array_filter([
                    $item->guru_pengajar_id, ...$item->pengajarTambahan->modelKeys(),
                ]));
            }
            $item->unsetRelation('pengajarTambahan');
        }
        return response()->json([
            'data' => $data,
            'guru' => Ptk::where(function($query){
                $query->where('sekolah_id', request()->sekolah_id);
                $query->whereDoesntHave('ptk_keluar', function($query){
                    $query->where('semester_id', request()->semester_id);
                });
                $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang', 'photo');
            })->orderBy('nama')->get(),
            'kelompok' => Kelompok::where(function($query) use ($kurikulum){
                $query->where('kurikulum', $kurikulum);
                //if($kurikulum != 2022){
                    $query->orWhere('kurikulum', 0);
                //}
            })->orderBy('kelompok_id')->get(),
            'rombel' => $rombel,
        ]);
    }
    public function simpan_pembelajaran(){
        request()->validate([
            'pembelajaran_id' => 'required|array',
            'pembelajaran_id.*' => 'uuid|distinct',
            'guru_pengajar_id' => 'required|array',
            'guru_pengajar_id.*.*' => 'uuid',
        ]);

        DB::transaction(function () {
            $rows = Pembelajaran::whereKey(array_values(request()->pembelajaran_id))
                ->orderBy('pembelajaran_id')->lockForUpdate()->get();
            abort_unless($rows->count() === count(request()->pembelajaran_id), 422, 'Data pembelajaran berubah. Muat ulang kelas.');
            foreach ($rows as $row) {
                $id = $row->getKey();
                $pilihan = request()->guru_pengajar_id[$id];
                $pkl = (string) $row->mata_pelajaran_id === Pembelajaran::MAPEL_PKL;
                abort_if(!$pkl && is_array($pilihan), 422, 'Hanya PKL yang dapat memiliki beberapa guru.');
                $guru = array_values(array_unique(Arr::wrap($pilihan)));
                if ($pkl && $guru) {
                    $jumlah = Ptk::where('sekolah_id', $row->sekolah_id)->whereKey($guru)->count();
                    abort_unless($jumlah === count($guru), 422, 'Guru PKL tidak sesuai dengan sekolah.');
                }
                $row->update([
                    'nama_mata_pelajaran' => request()->nama[$id],
                    'guru_pengajar_id' => array_shift($guru),
                    'kelompok_id' => request()->kelompok_id[$id],
                    'no_urut' => request()->no_urut[$id],
                ]);
                if ($pkl) {
                    $row->pengajarTambahan()->sync($guru);
                }
            }
        });
        return response()->json(['request' => request()->all()]);
    }

    public function hapus_pembelajaran(){
        DB::transaction(function () {
            $row = Pembelajaran::lockForUpdate()->findOrFail(request()->pembelajaran_id);
            $row->update([
                'guru_pengajar_id' => null,
                'kelompok_id' => null,
                'no_urut' => null,
            ]);
            $row->pengajarTambahan()->detach();
        });
    }
    /**
     * Hapus rombel MATPEL PILIHAN (jenis_rombel 16) — mis. rombel ganda karena dibuat ulang di Dapodik.
     * Hanya Administrator periode aktif, rombel sekolahnya sendiri, dan DITOLAK bila sudah ada nilai
     * (nilai akhir / sumatif) supaya nilai guru tidak ikut hilang. Soft delete: bila rombel masih ada di
     * Dapodik, sinkron berikutnya memunculkannya lagi.
     */
    public function hapus(){
        $semester = Semester::find(request()->semester_id);
        $admin = request()->user();
        if(!$semester || !$admin->hasRole('admin', $semester->nama)){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Hanya Administrator yang boleh menghapus rombel.',
            ], 403);
        }
        $rombel = RombonganBelajar::where('rombongan_belajar_id', request()->rombongan_belajar_id)
            ->where('sekolah_id', $admin->sekolah_id)
            ->first();
        if(!$rombel){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Rombel tidak ditemukan.',
            ], 404);
        }
        if((int) $rombel->jenis_rombel !== 16){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Hanya rombel Matpel Pilihan yang bisa dihapus dari sini.',
            ], 422);
        }
        $pembelajaranId = Pembelajaran::where('rombongan_belajar_id', $rombel->rombongan_belajar_id)->pluck('pembelajaran_id');
        $adaNilai = $pembelajaranId->isNotEmpty() && (
            NilaiAkhir::whereIn('pembelajaran_id', $pembelajaranId)->exists()
            || NilaiSumatif::whereIn('pembelajaran_id', $pembelajaranId)->exists()
        );
        if($adaNilai){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Rombel '.$rombel->nama.' sudah memiliki nilai, tidak bisa dihapus.',
            ], 422);
        }
        $rombel->delete();
        Log::info('Rombel matpel pilihan dihapus', [
            'admin' => $admin->email,
            'rombel' => $rombel->rombongan_belajar_id,
            'nama' => $rombel->nama,
            'semester_id' => $rombel->semester_id,
        ]);
        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Rombel '.$rombel->nama.' berhasil dihapus.',
        ]);
    }
    /**
     * Daftar anggota sebuah rombel. Untuk rombel selain reguler (mis. Matpel Pilihan, yang berisi siswa dari
     * banyak kelas) tiap siswa diberi `kelas` = rombel reguler-nya di semester yang sama, lalu diurutkan per
     * kelas → nama, supaya admin tahu siswa itu berasal dari XII AKL 1, XII BD, dst.
     */
    public function anggota_rombel(){
        $rombel = RombonganBelajar::find(request()->rombongan_belajar_id);
        $data = PesertaDidik::with(['agama'])->withWhereHas('anggota_rombel', function($query){
            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
        })->when($rombel, function($query) use ($rombel){
            // Kolom Rombel di dialog anggota (semua jenis rombel): rombel reguler siswa di semester yang sama.
            $query->with(['kelas' => function($query) use ($rombel){
                $query->where('rombongan_belajar.semester_id', $rombel->semester_id);
                $query->where('rombongan_belajar.jenis_rombel', 1);
            }]);
        })->orderByRaw('LOWER(nama) ASC')->get();
        if($rombel && (int) $rombel->jenis_rombel !== 1){
            $data = $data->sort(function($a, $b){
                return strnatcasecmp($a->kelas?->nama ?? '~', $b->kelas?->nama ?? '~') ?: strnatcasecmp($a->nama, $b->nama);
            })->values();
        }
        return response()->json([
            'data' => $data,
            'rombel' => $rombel,
        ]);
    }
    /**
     * Keluarkan anggota rombel. `anggota_rombel_id` boleh satu ID atau array (pilihan centang).
     * Hanya baris anggota_rombel di rombel itu yang di-soft delete: rombel reguler siswa tidak tersentuh, dan
     * nilai di rombel ini ikut tidak tampil (tersimpan, kembali bila anggotanya dikembalikan sinkron Dapodik).
     */
    public function hapus_anggota_rombel(){
        $data = [
            'color' => 'error',
            'title' => 'Gagal!',
            'text' => 'Permintaan tidak ditemukan!',
        ];
        if(request()->data == 'rombel'){
            $semester = Semester::find(request()->semester_id);
            $user = request()->user();
            if(!$semester || !$user->hasRole(['admin', 'waka', 'tu'], $semester->nama)){
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Anda tidak berhak mengeluarkan anggota rombel.',
                ], 403);
            }
            $ids = collect(Arr::wrap(request()->anggota_rombel_id))
                ->filter(fn($id) => is_string($id) && Str::isUuid($id))
                ->unique()->values();
            $anggota = $ids->isEmpty() ? collect() : AnggotaRombel::with(['peserta_didik:peserta_didik_id,nama', 'rombongan_belajar:rombongan_belajar_id,nama'])
                ->whereIn('anggota_rombel_id', $ids)
                ->where('sekolah_id', $user->sekolah_id)
                ->get();
            if($anggota->isEmpty()){
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Anggota Rombel tidak ditemukan. Silahkan muat ulang aplikasi!',
                ], 404);
            }
            $jumlah = AnggotaRombel::whereIn('anggota_rombel_id', $anggota->pluck('anggota_rombel_id'))->delete();
            Log::info('Anggota rombel dikeluarkan', [
                'user' => $user->email,
                'jumlah' => $jumlah,
                'rombel' => $anggota->pluck('rombongan_belajar.nama')->unique()->values()->all(),
                'siswa' => $anggota->pluck('peserta_didik.nama')->all(),
            ]);
            $sisa = $ids->count() - $anggota->count();
            return response()->json([
                'color' => 'success',
                'title' => 'Berhasil',
                'text' => $jumlah.' siswa berhasil dikeluarkan dari rombel.'.($sisa > 0 ? ' '.$sisa.' data tidak ditemukan.' : ''),
            ]);
        }
        if(request()->data == 'prakerin'){
            $find = AnggotaAktPd::find(request()->anggota_rombel_id);
            if($find){
                if($find->delete()){
                    $data = [
                        'color' => 'success',
                        'title' => 'Berhasil!',
                        'text' => 'Data Peserta Prakerin berhasil di hapus',
                    ];
                } else {
                    $data = [
                        'color' => 'error',
                        'title' => 'Gagal!',
                        'text' => 'Data Peserta Prakerin tidak ditemukan. Silahkan coba beberapa saat lagi!',
                    ];
                }
            } else {
                $data = [
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Data Peserta Prakerin di hapus. Silahkan coba beberapa saat lagi!',
                ];
            }
        }
        return response()->json($data);
    }
}
