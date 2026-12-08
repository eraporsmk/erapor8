<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\PraktikKerjaLapangan;
use App\Models\RombonganBelajar;
use App\Models\Dudi;
use App\Models\AktPd;
use App\Models\PesertaDidik;
use App\Models\TujuanPembelajaran;
use App\Models\TpPkl;
use App\Models\PdPkl;
use App\Models\NilaiPkl;
use App\Models\AbsensiPkl;
use App\Models\AnggotaAktPd;
use App\Models\Pembelajaran;

class PklController extends Controller
{
    private function resolvePklGuruIds($guruId, $semesterId = null, $rombonganBelajarId = null): array
    {
        $dapodikGuruIds = Pembelajaran::where('mata_pelajaran_id', 800001000)
            ->when($semesterId, function ($query) use ($semesterId) {
                $query->where('semester_id', $semesterId);
            })
            ->when($rombonganBelajarId, function ($query) use ($rombonganBelajarId) {
                $query->where('rombongan_belajar_id', $rombonganBelajarId);
            })
            ->where(function ($query) use ($guruId) {
                $query->where('guru_pengajar_id', $guruId)
                    ->orWhereHas('rombongan_belajar.anggota_rombel.peserta_didik.anggota_akt_pd.akt_pd.bimbing_pd', function ($q) use ($guruId) {
                        $q->where('guru_id', $guruId);
                    });
            })
            ->pluck('guru_id')
            ->filter()
            ->all();

        return array_values(array_unique(array_merge([$guruId], $dapodikGuruIds)));
    }
    private function resolveEffectivePklGuruId($guruId, $semesterId, $rombonganBelajarId)
    {
        $dapodikGuruId = Pembelajaran::where('mata_pelajaran_id', 800001000)
            ->where('guru_pengajar_id', $guruId)
            ->where('semester_id', $semesterId)
            ->where('rombongan_belajar_id', $rombonganBelajarId)
            ->value('guru_id');

        return $dapodikGuruId ?: $guruId;
    }
    public function index(){
        $guruIds = $this->resolvePklGuruIds(request()->guru_id, request()->semester_id);
        $data = PraktikKerjaLapangan::where(function($query) use ($guruIds){
            $query->whereIn('guru_id', $guruIds);
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
        })->with([
            'rombongan_belajar' => function($query) use ($guruIds){
                $query->withCount([
                    'anggota_rombel' => function($query) use ($guruIds){
                        $query->whereHas('peserta_didik', function($query) use ($guruIds){
                            $query->whereHas('pd_pkl', function($query) use ($guruIds){
                                $query->whereHas('praktik_kerja_lapangan', function($query) use ($guruIds){
                                    $query->whereIn('guru_id', $guruIds);
                                });
                            });
                        });
                    },
                ]);
            },
            'akt_pd.dudi'
        ])->withCount('pd_pkl')->orderBy(request()->sortby, request()->sortbydesc)
        ->when(request()->q, function($query){
            $query->where('nama', 'ILIKE', '%' . request()->q . '%');
            $query->orWhereHas('wali_kelas', function($query){
                $query->where('nama', 'ILIKE', '%' . request()->q . '%');
            });
            $query->orWhereHas('jurusan_sp', function($query){
                $query->where('nama_jurusan_sp', 'ILIKE', '%' . request()->q . '%');
            });
            $query->orWhereHas('kurikulum', function($query){
                $query->where('nama_kurikulum', 'ILIKE', '%' . request()->q . '%');
            });
        })->paginate(request()->per_page);
        return response()->json(['status' => 'success', 'data' => $data]);
    }
    public function simpan(){
        request()->validate(
            [
                'tingkat' => 'required',
                'rombongan_belajar_id' => 'required',
                'dudi_id' => 'required',
                'akt_pd_id' => 'required',
                'tanggal_mulai' => 'required',
                'tanggal_selesai' => 'required',
                'instruktur' => 'required',
            ],
            [
                'tingkat.required' => 'Tingkat Kelas tidak boleh kosong!',
                'rombongan_belajar_id.required' => 'Rombongan Belajar tidak boleh kosong!',
                'dudi_id.required' => 'DUDI tidak boleh kosong!',
                'akt_pd_id.required' => 'Perjanjian Kerja Sama (PKS) tidak boleh kosong!',
                'tanggal_mulai.required' => 'Tanggal Mulai tidak boleh kosong!',
                'tanggal_selesai.required' => 'Tanggal Selesai tidak boleh kosong!',
                'instruktur.required' => 'Nama Lengkap Instruktur tidak boleh kosong!',
            ]
        );
        $insert = 0;
        if(request()->tp_id){
            $effectiveGuruId = $this->resolveEffectivePklGuruId(request()->guru_id, request()->semester_id, request()->rombongan_belajar_id);
            $pkl = PraktikKerjaLapangan::create([
                'sekolah_id' => request()->sekolah_id,
                'guru_id' => $effectiveGuruId,
                'rombongan_belajar_id' => request()->rombongan_belajar_id,
                'akt_pd_id' => request()->akt_pd_id,
                'tanggal_mulai' => request()->tanggal_mulai,
                'tanggal_selesai' => request()->tanggal_selesai,
                'semester_id' => request()->semester_id,
                'instruktur' => request()->instruktur,
                'nip' => request()->nip,
            ]);
            foreach(request()->tp_id as $tp_id){
                TpPkl::create([
                    'tp_id' => $tp_id,
                    'pkl_id' => $pkl->pkl_id,
                ]);
                $insert++;
            }
            $anggota_akt_pd = AnggotaAktPd::whereHas('anggota_rombel', function($query){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            })->where('akt_pd_id', request()->akt_pd_id)->get();
            foreach($anggota_akt_pd as $anggota){
                PdPkl::create([
                    'peserta_didik_id' => $anggota->peserta_didik_id,
                    'pkl_id' => $pkl->pkl_id,
                ]);
            }
            if($insert){
                $data = [
                    'color' => 'success',
                    'title' => 'Berhasil!',
                    'text' => 'Rencana Penilaian PKL berhasil disimpan',
                ];
            } else {
                $data = [
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Rencana Penilaian PKL gagal disimpan. Silahkan coba beberapa saat lagi!',
                ];
            }
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Rencana Penilaian PKL gagal disimpan. Pastikan telah memilih Tujuan Pembelajaran!',
            ];
        }
        return response()->json($data);
    }
    public function get_data(){
        $aksi = str_replace('-', '_', request()->data);
        $function = 'get_'.$aksi;
        $data = $this->{$function}();
        return response()->json($data);
    }
    private function get_rombel(){
        $data = RombonganBelajar::where(function($query){
            if(request()->tingkat){
                $query->where('tingkat', request()->tingkat);
            }
            if(request()->semester_id){
                $query->where('semester_id', request()->semester_id);
            }
            if(request()->sekolah_id){
                $query->where('sekolah_id', request()->sekolah_id);
            }
            $query->where(function($q){
                $q->whereHas('pembelajaran', function($q2){
                    $q2->where('mata_pelajaran_id', 800001000);
                    $q2->where('semester_id', request()->semester_id);
                    $q2->where(function($q3){
                        $q3->where('guru_id', request()->guru_id)
                           ->orWhere('guru_pengajar_id', request()->guru_id);
                    });
                })->orWhere(function($q2){
                    $q2->whereHas('pembelajaran', function($q3){
                        $q3->where('mata_pelajaran_id', 800001000);
                        $q3->where('semester_id', request()->semester_id);
                    });
                    $q2->whereHas('anggota_rombel.peserta_didik.anggota_akt_pd.akt_pd.bimbing_pd', function($q3){
                        $q3->where('guru_id', request()->guru_id);
                    });
                });
            });
        })->orderBy('nama')->get();
        return $data;
    }
    private function get_dudi(){
        $guruIds = $this->resolvePklGuruIds(request()->guru_id, request()->semester_id, request()->rombongan_belajar_id);
        $data = Dudi::where(function($query) use ($guruIds){
            $query->where('sekolah_id', request()->sekolah_id);
            $query->whereHas('akt_pd', function($query) use ($guruIds){
                $query->whereHas('anggota_akt_pd', function($query){
                    $query->whereHas('anggota_rombel', function($query){
                        $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                    });
                });
                $query->whereHas('bimbing_pd', function($query) use ($guruIds){
                    $query->whereIn('guru_id', $guruIds);
                });
            });
        })->orderBy('nama')->get();
        return $data;
    }
    private function get_akt_pd(){
        $guruIds = $this->resolvePklGuruIds(request()->guru_id, request()->semester_id, request()->rombongan_belajar_id);
        $data = AktPd::where(function($query) use ($guruIds){
            $query->where('sekolah_id', request()->sekolah_id);
            $query->whereHas('dudi', function($query){
                $query->where('mou.dudi_id', request()->dudi_id);
            });
            $query->whereHas('anggota_akt_pd', function($query){
                $query->whereHas('anggota_rombel', function($query){
                    $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                });
            });
            $query->whereHas('bimbing_pd', function($query) use ($guruIds){
                $query->whereIn('guru_id', $guruIds);
            });
        })->with(['pembimbing'])->orderBy('judul_akt_pd')->get();
        return $data;
    }
    private function get_tp(){
        $guruIds = $this->resolvePklGuruIds(request()->guru_id, request()->semester_id);
        $data = TujuanPembelajaran::whereHas('tp_mapel', function($query) use ($guruIds){
            $query->whereIn('guru_id', $guruIds);
            $query->where('mata_pelajaran_id', 800001000);
            $query->where('semester_id', request()->semester_id);
        })->get();
        return $data;
    }
    public function get_detil(){
        $data = PraktikKerjaLapangan::with(['rombongan_belajar', 'tp_pkl'])->find(request()->pkl_id);
        return $data;
    }
    public function save(){
        $insert = 0;
        $text = 'Rencana Penilaian PKL';
        if(request()->aksi == 'nilai'){
            $text = 'Nilai PKL';
            foreach(request()->nilai as $uuid => $nilai){
                $segments = Str::of($uuid)->split('/[\s#]+/');
                $peserta_didik_id = $segments->last();
                $tp_id = $segments->first();
                if ($nilai === null || $nilai === '') {
                    NilaiPkl::where('peserta_didik_id', $peserta_didik_id)
                        ->where('pkl_id', request()->pkl_id)
                        ->where('tp_id', $tp_id)
                        ->delete();
                    $insert++;
                    continue;
                }
                NilaiPkl::updateOrCreate(
                    [
                        'peserta_didik_id' => $peserta_didik_id,
                        'pkl_id' => request()->pkl_id,
                        'tp_id' => $tp_id,
                    ],
                    [
                        'nilai' => $nilai,
                        'deskripsi' => isset(request()->deskripsi[$uuid]) ? request()->deskripsi[$uuid] : NULL,
                    ]
                );
                $insert++;
            }
            foreach(request()->catatan as $peserta_didik_id => $catatan){
                $find = PdPkl::where('peserta_didik_id', $peserta_didik_id)->where('pkl_id', request()->pkl_id)->first();
                if($find){
                    $find->catatan = $catatan;
                    $find->save();
                }
            }
        } elseif(request()->aksi == 'absen'){
            $text = 'Absensi PKL';
            foreach(request()->peserta_didik_id as $peserta_didik_id){
                AbsensiPkl::updateOrCreate(
                    [
                        'peserta_didik_id' => $peserta_didik_id,
                        'pkl_id' => request()->pkl_id,
                    ],
                    [
                        'sakit' => request()->sakit[$peserta_didik_id],
                        'izin' => request()->izin[$peserta_didik_id],
                        'alpa' => request()->alpa[$peserta_didik_id],
                    ]
                );
                $insert++;
            }
        } elseif(request()->aksi == 'hapus'){
            $find = PraktikKerjaLapangan::find(request()->pkl_id);
            if($find){
                if($find->delete()){
                    $data = [
                        'color' => 'success',
                        'title' => 'Berhasil!',
                        'text' => 'Rencana Penilaian PKL berhasil dihapus',
                    ];
                } else {
                    $data = [
                        'color' => 'error',
                        'title' => 'Gagal!',
                        'text' => 'Rencana Penilaian PKL Gagal dihapus',
                    ];
                }
            } else {
                $data = [
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Rencana Penilaian PKL tidak ditemukan',
                ];
            }
            return response()->json($data);
        } else {
            request()->validate(
                [
                    'tingkat' => 'required',
                    'rombongan_belajar_id' => 'required',
                    'dudi_id' => 'required',
                    'akt_pd_id' => 'required',
                    'tanggal_mulai' => 'required',
                    'tanggal_selesai' => 'required',
                    'instruktur' => 'required',
                ],
                [
                    'tingkat.required' => 'Tingkat Kelas tidak boleh kosong!',
                    'rombongan_belajar_id.required' => 'Rombongan Belajar tidak boleh kosong!',
                    'dudi_id.required' => 'DUDI tidak boleh kosong!',
                    'akt_pd_id.required' => 'Perjanjian Kerja Sama (PKS) tidak boleh kosong!',
                    'tanggal_mulai.required' => 'Tanggal Mulai tidak boleh kosong!',
                    'tanggal_selesai.required' => 'Tanggal Selesai tidak boleh kosong!',
                    'instruktur.required' => 'Nama Lengkap Instruktur tidak boleh kosong!',
                ]
            );
        }
        if(request()->aksi == 'add'){
            if(request()->tp_id){
                $effectiveGuruId = $this->resolveEffectivePklGuruId(request()->guru_id, request()->semester_id, request()->rombongan_belajar_id);
                $pkl = PraktikKerjaLapangan::create([
                    'sekolah_id' => request()->sekolah_id,
                    'guru_id' => $effectiveGuruId,
                    'rombongan_belajar_id' => request()->rombongan_belajar_id,
                    'akt_pd_id' => request()->akt_pd_id,
                    'tanggal_mulai' => request()->tanggal_mulai,
                    'tanggal_selesai' => request()->tanggal_selesai,
                    'semester_id' => request()->semester_id,
                    'instruktur' => request()->instruktur,
                    'nip' => request()->nip,
                ]);
                foreach(request()->tp_id as $tp_id){
                    TpPkl::create([
                        'tp_id' => $tp_id,
                        'pkl_id' => $pkl->pkl_id,
                    ]);
                    $insert++;
                }
                $anggota_akt_pd = AnggotaAktPd::whereHas('anggota_rombel', function($query){
                    $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                })->where('akt_pd_id', request()->akt_pd_id)->get();
                foreach($anggota_akt_pd as $anggota){
                    PdPkl::create([
                        'peserta_didik_id' => $anggota->peserta_didik_id,
                        'pkl_id' => $pkl->pkl_id,
                    ]);
                }
            }
        }
        if(request()->aksi == 'edit'){
            $pkl = PraktikKerjaLapangan::find(request()->pkl_id);
            $pkl->rombongan_belajar_id = request()->rombongan_belajar_id;
            $pkl->akt_pd_id = request()->akt_pd_id;
            $pkl->tanggal_mulai = request()->tanggal_mulai;
            $pkl->tanggal_selesai = request()->tanggal_selesai;
            $pkl->semester_id = request()->semester_id;
            $pkl->instruktur = request()->instruktur;
            $pkl->nip = request()->nip;
            $pkl->save();
            foreach(request()->tp_id as $tp_id){
                TpPkl::updateOrCreate([
                    'tp_id' => $tp_id,
                    'pkl_id' => $pkl->pkl_id,
                ]);
                $insert++;
            }
            TpPkl::where('pkl_id', request()->pkl_id)->whereNotIn('tp_id', request()->tp_id)->delete();
            $anggota_akt_pd = AnggotaAktPd::whereHas('anggota_rombel', function($query){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            })->where('akt_pd_id', request()->akt_pd_id)->get();
            $peserta_didik_id = [];
            foreach($anggota_akt_pd as $anggota){
                $peserta_didik_id[] = $anggota->peserta_didik_id;
                PdPkl::updateOrCreate([
                    'peserta_didik_id' => $anggota->peserta_didik_id,
                    'pkl_id' => $pkl->pkl_id,
                ]);
            }
            PdPkl::where('pkl_id', request()->pkl_id)->whereNotIn('peserta_didik_id', $peserta_didik_id)->delete();
        }
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => $text.' berhasil disimpan',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => $text.' gagal disimpan. Tidak ada TP terpilih!',
            ];
        }
        return response()->json($data);
    }
    public function get_pkl(){
        $guruIds = $this->resolvePklGuruIds(request()->guru_id, request()->semester_id, request()->rombongan_belajar_id);
        $data = PraktikKerjaLapangan::where(function($query) use ($guruIds){
            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            $query->whereIn('guru_id', $guruIds);
        })->orderBy('created_at')->get();
        return $data;
    }
    public function get_siswa(){
        $data = [
            'siswa' => PesertaDidik::select('peserta_didik_id', 'nama', 'nisn', 'photo')->withWhereHas('pd_pkl', function($query){
                $query->where('pkl_id', request()->pkl_id);
            })->whereHas('anggota_rombel', function($query){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            })->with([
                'nilai_pkl' => function($query){
                    $query->where('pkl_id', request()->pkl_id);
                },
                'absensi_pkl' => function($query){
                    $query->where('pkl_id', request()->pkl_id);
                }
            ])->orderByRaw('LOWER(nama) ASC')->get(),
            'tp' => TujuanPembelajaran::withWhereHas('tp_pkl', function($query){
                $query->where('pkl_id', request()->pkl_id);
            })->orderBy('deskripsi')->get(),
        ];
        return $data;
    }
    public function get_rapor(){
        $guruIds = $this->resolvePklGuruIds(request()->guru_id, request()->semester_id);
        $data = PesertaDidik::select('peserta_didik_id', 'nama', 'nisn', 'photo')->withWhereHas('all_pd_pkl', function($query) use ($guruIds){
            $query->withCount(['nilai_pkl' => function($query) use ($guruIds){
                $query->whereHas('praktik_kerja_lapangan', function($query) use ($guruIds){
                    $query->whereIn('guru_id', $guruIds);
                    $query->where('semester_id', request()->semester_id);
                });    
            }]);
            $query->withWhereHas('praktik_kerja_lapangan', function($query) use ($guruIds){
                $query->whereIn('guru_id', $guruIds);
                $query->where('semester_id', request()->semester_id);
            });
        })->withWhereHas('pd_pkl', function($query) use ($guruIds){
            $query->withWhereHas('praktik_kerja_lapangan', function($query) use ($guruIds){
                $query->whereIn('guru_id', $guruIds);
                $query->where('semester_id', request()->semester_id);
            });
        })->with([
            'kelas' => function($query){
                $query->where('jenis_rombel', 1);
                $query->where('rombongan_belajar.semester_id', request()->semester_id);
            },
        ])->orderByRaw('LOWER(nama) ASC')->get();
        return $data;
    }
}
