<?php

namespace App\Http\Controllers;
set_time_limit(0);
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Models\Semester;
use App\Models\Sekolah;
use App\Models\CapaianPembelajaran;
use App\Models\RombonganBelajar;
use App\Models\Pembelajaran;
use App\Models\MatevRapor;
use App\Models\SyncLog;
use App\Models\Setting;
use App\Models\MstWilayah;
use App\Models\User;
use App\Models\Role;
use App\Models\Team;
use Carbon\Carbon;
use Storage;
use Artisan;
use DB;

class SinkronisasiController extends Controller
{
    public function __construct()
    {
        set_time_limit(0);
    }
    public function index(){
        $file = 'proses_sync_'.request()->sekolah_id.'.json';
        if(Storage::disk('public')->exists($file)){
			Storage::disk('public')->delete($file);
		}
        $error = NULL;
        $jam_sinkron = jam_sinkron();
        $data_sinkron = [];
        $dapodik = NULL;
        if(!$jam_sinkron){
            $getDapodik = ($this->data_dapodik()) ?? NULL;
            $erapor = $this->ref_erapor();
            if($getDapodik && !$getDapodik['error']){
                $dapodik = $getDapodik['dapodik'];
            } else {
                $error = $getDapodik;
            }
            $general = [
                [
                    'nama' => 'Sekolah',
                    'dapodik' => 1,
                    'erapor' => $erapor['sekolah'],
                    'sinkron' => $erapor['sekolah'],
                    'aksi' => 'sekolah',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'GTK',
                    'dapodik' => ($dapodik) ? $dapodik->ptk_terdaftar : 0,
                    'erapor' => $erapor['ptk'],
                    'sinkron' => $erapor['ptk'],
                    'aksi' => 'ptk',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'Rombongan Belajar',
                    'dapodik' => ($dapodik) ? $dapodik->rombongan_belajar : 0,
                    'erapor' => $erapor['rombongan_belajar'],
                    'sinkron' => $erapor['rombongan_belajar'],
                    'aksi' => 'rombongan_belajar',
                    'server' => 'dapodik',
                    'icon' => TRUE,
                    'html' => 'Jumlah Rombel Reguler &amp; Rombel Matpel Pilihan',
                ],
                [
                    'nama' => 'Peserta Didik Aktif',
                    'dapodik' => ($dapodik) ? $dapodik->registrasi_peserta_didik : 0,
                    'erapor' => $erapor['peserta_didik_aktif'],
                    'sinkron' => $erapor['peserta_didik_aktif'],
                    'aksi' => 'peserta_didik_aktif',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'Peserta Didik Keluar',
                    'dapodik' => ($dapodik) ? $dapodik->siswa_keluar_dapodik : 0,
                    'erapor' => $erapor['peserta_didik_keluar'],
                    'sinkron' => $erapor['peserta_didik_keluar'],
                    'aksi' => 'peserta_didik_keluar',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'Anggota Rombel Matpel Pilihan',
                    'dapodik' => ($dapodik) ? $dapodik->anggota_rombel_pilihan : 0,
                    'erapor' => $erapor['anggota_rombel_pilihan'],
                    'sinkron' => $erapor['anggota_rombel_pilihan'],
                    'aksi' => 'anggota_rombel_pilihan',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'Pembelajaran',
                    'dapodik' => ($dapodik) ? $dapodik->pembelajaran_dapodik : 0,
                    'erapor' => $erapor['pembelajaran'],
                    'sinkron' => $erapor['pembelajaran'],
                    'aksi' => 'pembelajaran',
                    'server' => 'dapodik',
                    'icon' => TRUE,
                    'html' => 'Jumlah Pembelajaran Reguler &amp; Pembelajaran Matpel Pilihan',
                ],
                [
                    'nama' => 'Ekstrakurikuler',
                    'dapodik' => ($dapodik) ? $dapodik->ekskul_dapodik : 0,
                    'erapor' => $erapor['ekstrakurikuler'],
                    'sinkron' => $erapor['ekstrakurikuler'],
                    'aksi' => 'ekstrakurikuler',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'Anggota Ekstrakurikuler',
                    'dapodik' => ($dapodik) ? $dapodik->anggota_ekskul_dapodik : 0,
                    'erapor' => $erapor['anggota_ekskul'],
                    'sinkron' => $erapor['anggota_ekskul'],
                    'aksi' => 'anggota_ekskul',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
            ];
            $smk = [
                [
                    'nama' => 'Relasi Dunia Usaha & Industri',
                    'dapodik' => ($dapodik) ? $dapodik->dudi_dapodik : 0,
                    'erapor' => $erapor['dudi'],
                    'sinkron' => $erapor['dudi'],
                    'aksi' => 'dudi',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
            ];
            if($erapor['data']?->bentuk_pendidikan_id && $erapor['data']?->bentuk_pendidikan_id === 15){
                $data_sinkron = array_merge($general, $smk);
            } else {
                $data_sinkron = $general;
            }
        }
        $data = [
            'jam_sinkron' => $jam_sinkron,
            'data_sinkron' => $data_sinkron,
            'error' => $error,
        ];
        return response()->json($data);
    }
    public function data_dapodik(){
        /*try {
            $semester = Semester::find(request()->semester_id);
            $user = auth()->user();
            $data_sync = [
                'username_dapo'		=> $user->email,
                'password_dapo'		=> $user->password,
                'npsn'				=> $user->sekolah->npsn,
                'tahun_ajaran_id'	=> $semester->tahun_ajaran_id,
                'semester_id'		=> $semester->semester_id,
                'sekolah_id'		=> $user->sekolah->sekolah_id,
            ];
            $response = http_client('status', $data_sync);
            if($response){
                $data = [
                    'error' => FALSE,
                    'dapodik' => $response->dapodik,
                    'message' => NULL,
                ];
            } else {
                $data = [
                    'error' => TRUE,
                    'dapodik' => [],
                    'message' => $response->message,
                ];
            }
        } catch (\Exception $e){
            $data = [
                'error' => TRUE,
                'dapodik' => [],
                'message' => $e->getMessage(),
            ];
        }*/
        $data = [
            'error' => TRUE,
            'dapodik' => [],
            'message' => 'Pengambilan Dapodik ditutup. Proses Pengambilan Dapodik hanya melalui aplikasi Synchronizer v.2. Silahkan unduh <a href="https://s.id/eRaporSMK8154" target="_blank">disini</a>',
        ];
        return $data;
    }
    private function ref_erapor(){
        $sekolah = Sekolah::withCount([
            'ptk' => function($query){
                $query->where('is_dapodik', 1);
                if(Schema::hasTable('ptk_keluar')){
                    $query->whereDoesntHave('ptk_keluar', function($query){
                        $query->where('semester_id', request()->semester_id);
                    });
                }
            }, 
            'rombongan_belajar' => function($query){
                $query->where('semester_id', request()->semester_id);
                $query->whereIn('jenis_rombel', [1, 8, 9, 16]);
            },
            'peserta_didik as pd_aktif_count' => function($query){
                $query->whereHas('anggota_rombel', function($query){
                    $query->where('semester_id', request()->semester_id);
                    $query->whereHas('rombongan_belajar', function($query){
                        $query->where('jenis_rombel', 1);
                    });
                });
                $query->whereDoesntHave('pd_keluar', function($query){
                    $query->where('semester_id', request()->semester_id);
                });
            },
            'peserta_didik as pd_keluar_count' => function($query){
                $query->whereHas('pd_keluar', function($query){
                    $query->where('semester_id', request()->semester_id);
                });
            },
            'anggota_rombel as anggota_rombel_pilihan' => function($query){
                $query->where('semester_id', request()->semester_id);
                $query->whereHas('rombongan_belajar', function($query){
                    $query->where('semester_id', request()->semester_id);
                    $query->where('jenis_rombel', 16);
                });
            },
            'pembelajaran' => function($query){
                $query->where('semester_id', request()->semester_id);
            },
            'ekstrakurikuler' => function($query){
                $query->where('semester_id', request()->semester_id);
            },
            'anggota_rombel as anggota_ekskul_count' => function($query){
                $query->where('semester_id', request()->semester_id);
                $query->whereHas('rombongan_belajar', function($query){
                    $query->where('semester_id', request()->semester_id);
                    $query->where('jenis_rombel', 51);
                });
                $query->whereHas('peserta_didik', function($query){
                    $query->doesntHave('pd_keluar');
                });
            },
            'dudi'
        ])->find(request()->sekolah_id);
        $ref_cp_sync = NULL;
        try {
            $ref_cp_sync = CapaianPembelajaran::where(function($query){
                $query->whereIsDir(1);
            })->count();
        } catch (\Exception $e){
            $ref_cp_sync = '<a data-bs-toggle="tooltip" data-bs-placement="top" data-bs-html="true" title="" data-bs-original-title="Jalankan<br><strong>php artisan erapor:update</strong>">
            <i class="fa-regular fa-circle-question"></i>
        </a>';
        }
        return [
            'sekolah' => $sekolah->sinkron,
            'ptk' => $sekolah->ptk_count,
            'rombongan_belajar' => $sekolah->rombongan_belajar_count,
            'peserta_didik_aktif' => $sekolah->pd_aktif_count,
            'peserta_didik_keluar' => $sekolah->pd_keluar_count,
            'anggota_rombel_pilihan' => $sekolah->anggota_rombel_pilihan,
            'pembelajaran' => $sekolah->pembelajaran_count,
            'ekstrakurikuler' => $sekolah->ekstrakurikuler_count,
            'anggota_ekskul' => $sekolah->anggota_ekskul_count,
            'dudi' => $sekolah->dudi_count,
            'data' => $sekolah,
        ];
    }
    public function proses_sync(){
        $argumen = ['satuan' => request()->satuan, 'akses' => 1, 'sekolah_id' => request()->sekolah_id, 'semester_id' => request()->semester_id];
        Artisan::call('sinkron:'.request()->tujuan, $argumen);
    }
    public function hitung(){
        $file = 'proses_sync_'.request()->route('sekolah_id').'.json';
        $json = NULL;
        if(Storage::disk('public')->exists($file)){
			$json = Storage::disk('public')->get($file);
		}
		$data = [
            'output' => json_decode($json),
            'json' => $json,
            'file' => $file,
        ];
        return response()->json($data);
    }
    public function rombongan_belajar(){
        $data = RombonganBelajar::where(function($query){
            $query->whereIn('jenis_rombel', [1, 16]);
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
        })->with([
            'wali_kelas' => function($query){
                $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            },
        ])
        ->withCount([
            'pembelajaran' => function($query){
                $query->with(['mata_pelajaran']);
                $query->whereNotNull('kelompok_id');
                $query->whereNotNull('no_urut');
                $query->whereNull('induk_pembelajaran_id');
            },
            'pembelajaran as matev' => function($query){
                $query->whereNotNull('kelompok_id');
                $query->whereNotNull('no_urut');
                $query->whereNull('induk_pembelajaran_id');
                $query->has('matev_rapor');
            },
            'pembelajaran as matev_terkirim' => function($query){
                $query->whereNotNull('kelompok_id');
                $query->whereNotNull('no_urut');
                $query->whereNull('induk_pembelajaran_id');
                $query->whereHas('matev_rapor', function($query){
                    $query->where('status', 1);
                });
            },
        ])
        ->orderBy(request()->sortby, request()->sortbydesc)
        ->orderBy('nama', request()->sortbydesc)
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
        return response()->json([
            'status' => 'success', 
            'data' => $data,
            'request' => request()->all(),
        ]);
    }
    public function matev_rapor($repeat = NULL){
        $rombel = RombonganBelajar::with('sekolah')->find(request()->rombongan_belajar_id);
        $getMatev = getMatev($rombel->sekolah_id, $rombel->sekolah->npsn, $rombel->semester_id);
        if($getMatev){
            $jml_pembelajaran = Pembelajaran::where(function($query){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                $query->whereNotNull('kelompok_id');
                $query->whereNotNull('no_urut');
                $query->whereNull('induk_pembelajaran_id');
            })->count();
            $filtered = $getMatev->filter(function ($value, $key) {
                return $value->rombongan_belajar_id == request()->rombongan_belajar_id;
            });
            if($filtered->count()){
                MatevRapor::where('rombongan_belajar_id', request()->rombongan_belajar_id)->delete();
                foreach($filtered->all() as $matev){
                    DB::table('dapodik.matev_rapor')->updateOrInsert(
                        ['id_evaluasi' => $matev->id_evaluasi],
                        [
                            'rombongan_belajar_id' => $matev->rombongan_belajar_id,
                            'mata_pelajaran_id' => $matev->mata_pelajaran_id,
                            'pembelajaran_id' => $matev->pembelajaran_id,
                            'nm_mata_evaluasi' => $matev->nm_mata_evaluasi,
                            'a_dari_template' => $matev->a_dari_template,
                            'no_urut' => $matev->no_urut,
                            'create_date' => $matev->create_date,
                            'last_update' => $matev->last_update,
                            'soft_delete' => $matev->soft_delete,
                            'last_sync' => $matev->last_sync,
                            'updater_id' => $matev->updater_id,
                        ]
                    );
                }
                if($jml_pembelajaran > $filtered->count()){
                    $this->createMatev(request()->rombongan_belajar_id);
                }
                $data = [
                    'color' => 'success',
                    'title' => 'Berhasil!',
                    'text' => $jml_pembelajaran.' Mata Evaluasi berhasil di ambil dari Dapodik',
                    'request' => request()->all(),
                ];
            } else {
                $this->createMatev(request()->rombongan_belajar_id);
                $data = [
                    'color' => 'success',
                    'title' => 'Berhasil!',
                    'text' => 'Mata Evaluasi berhasil di generate dari kelas '.request()->nama_kelas.'!',
                    'request' => request()->all(),
                ];
            }
        } else {
            $pembelajaran = Pembelajaran::where(function($query){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                $query->whereNotNull('kelompok_id');
                $query->whereNotNull('no_urut');
                $query->whereNull('induk_pembelajaran_id');
            })->orderBy('mata_pelajaran_id')->get();
            $insert = 0;
            $pembelajaran_id = [];
            foreach($pembelajaran as $mapel){
                $insert++;
                $pembelajaran_id[] = $mapel->pembelajaran_id;
                MatevRapor::updateOrCreate(
                    [
                        'rombongan_belajar_id' => $mapel->rombongan_belajar_id,
                        'mata_pelajaran_id' => $mapel->mata_pelajaran_id,
                        'pembelajaran_id' => $mapel->pembelajaran_id,
                    ],
                    [
                        'nm_mata_evaluasi' => Str::of($mapel->mata_pelajaran->nama)->limit(40),
                        'a_dari_template' => 1,
                        'no_urut' => $mapel->no_urut,
                        'create_date' => Carbon::now()->subHour(),
                        'last_update' => Carbon::now(),
                        'soft_delete' => 0,
                        'last_sync' => Carbon::now()->timezone('UTC')->subMinutes(30),
                        'updater_id' => Str::uuid(),
                    ]
                );
            }
            MatevRapor::where('rombongan_belajar_id', request()->rombongan_belajar_id)->whereNotIn('pembelajaran_id', $pembelajaran_id)->update(['soft_delete' => 0]);
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => $insert.' Mata Evaluasi berhasil di generate dari kelas '.request()->nama_kelas.'!',
                'request' => request()->all(),
            ];
            if(!$repeat){
                return $this->matev_rapor(1);
            }
        }
        return response()->json($data);
    }
    private function createMatev($rombongan_belajar_id){
        $pembelajaran = Pembelajaran::with('mata_pelajaran')->where(function($query) use ($rombongan_belajar_id){
            $query->where('rombongan_belajar_id', $rombongan_belajar_id);
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->whereNull('induk_pembelajaran_id');
            $query->doesntHave('matev_rapor');
        })->orderBy('mata_pelajaran_id')->get();
        $insert = 0;
        $pembelajaran_id = [];
        foreach($pembelajaran as $mapel){
            $insert++;
            $pembelajaran_id[] = $mapel->pembelajaran_id;
            MatevRapor::updateOrCreate(
                [
                    'rombongan_belajar_id' => $mapel->rombongan_belajar_id,
                    'mata_pelajaran_id' => $mapel->mata_pelajaran_id,
                    'pembelajaran_id' => $mapel->pembelajaran_id,
                ],
                [
                    'nm_mata_evaluasi' => Str::of($mapel->mata_pelajaran->nama)->limit(40),
                    'a_dari_template' => 1,
                    'no_urut' => $mapel->no_urut,
                    'create_date' => Carbon::now()->subHour(),
                    'last_update' => Carbon::now(),
                    'soft_delete' => 0,
                    'last_sync' => Carbon::now()->timezone('UTC')->subMinutes(30),
                    'updater_id' => Str::uuid(),
                ]
            );
        }
    }
    public function kirim_nilai(){
        $user = auth()->user();
        $updater_id = getUpdaterID($user->sekolah_id, $user->sekolah->npsn, request()->semester_id, $user->email);
        $insert = 0;
        $nilai = 0;
        $all_response = [];
        try {
            $matev_rapor = MatevRapor::with(['pembelajaran' => function($query){
                $query->with(['all_nilai_akhir_pengetahuan', 'all_nilai_akhir_kurmer', 'deskripsi_mata_pelajaran']);
            }])->where(function($query){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            })->get();
            foreach($matev_rapor as $matev){
                $insert++;
                $insert_matev = $matev->toArray();
                unset($insert_matev['status'], $insert_matev['pembelajaran']);
                $insert_matev['last_update'] = Carbon::now()->addHour(6);
                $insert_matev['last_sync'] = Carbon::now()->addMinutes(330);
                $insert_matev['updater_id'] = $updater_id;
                $insert_matev['nm_mata_evaluasi'] = Str::limit($matev->nm_mata_evaluasi, 40);
                $response = Http::withToken(request()->token_dapodik)->post(request()->url_dapodik.'/WebService/postMatevRapor?npsn='.request()->npsn.'&semester_id='.request()->semester_id, $insert_matev);
                if($response->successful()){
                    $matev_dapo = $response->object();
                    if($matev_dapo->success){
                        $matev->status = 1;
                        $matev->save();
                        $params = [];
                        if($matev->pembelajaran->all_nilai_akhir_pengetahuan->count()){
                            foreach($matev->pembelajaran->all_nilai_akhir_pengetahuan as $nilai_akhir){
                                $params[] = [
                                    'nilai_id' => $nilai_akhir->nilai_akhir_id,
                                    'id_evaluasi' => $matev->id_evaluasi,
                                    'anggota_rombel_id' => $nilai_akhir->anggota_rombel_id,
                                    'nilai_kognitif_angka' => $nilai_akhir->nilai,
                                    //'a_beku' => 1,
                                    'create_date' => Carbon::now()->timezone('UTC')->subHour(),
                                    'last_update' => Carbon::now()->timezone('UTC'),
                                    'soft_delete' => 0,
                                    'last_sync' => Carbon::now()->timezone('UTC')->subMinutes(30),
                                    'updater_id' => $updater_id,
                                ];
                            }
                        } else {
                            foreach($matev->pembelajaran->all_nilai_akhir_kurmer as $nilai_akhir){
                                $params[] = [
                                    'nilai_id' => $nilai_akhir->nilai_akhir_id,
                                    'id_evaluasi' => $matev->id_evaluasi,
                                    'anggota_rombel_id' => $nilai_akhir->anggota_rombel_id,
                                    'nilai_kognitif_angka' => $nilai_akhir->nilai,
                                    //'ket_kognitif' => $deskripsi,
                                    //'a_beku' => 1,
                                    'create_date' => Carbon::now()->timezone('UTC')->subHour(),
                                    'last_update' => Carbon::now()->timezone('UTC'),
                                    'soft_delete' => 0,
                                    'last_sync' => Carbon::now()->timezone('UTC')->subMinutes(30),
                                    'updater_id' => $updater_id,
                                ];
                            }
                        }
                        if(count($params)){
                            foreach($params as $param){
                                $kirim_nilai = Http::withToken(request()->token_dapodik)->post(request()->url_dapodik.'/WebService/postNilai?npsn='.request()->npsn.'&semester_id='.request()->semester_id.'&table=rapor', $param);
                                if($kirim_nilai->successful()){
                                    $nilai_dapo = $kirim_nilai->object();
                                    if($nilai_dapo->success){
                                        $nilai++;
                                    }
                                }
                            }
                        }
                    }
                }
                $all_response[] = $response;
            }
        } catch (\Exception $e){
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Gagal terkoneksi ke Web Services Dapodik. Silahkan periksa kembali isian Anda!',
                'message' => $e->getMessage(),
            ];
            return response()->json($data);
        }
        $data = [
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => $insert.' Mata Evaluasi dan '.$nilai.' Nilai Akhir berhasil di kirim dari kelas '.request()->nama_kelas.'!',
            'request' => request()->all(),
            'all_response' => $all_response,
        ];
        return response()->json($data);
    }
    public function get_matev_rapor(){
        $data = MatevRapor::withWhereHas('pembelajaran', function($query){
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
            $query->with(['guru' => function($query){
                $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            }]);
        })->orderBy(request()->sortby, request()->sortbydesc)
        ->orderBy('rombongan_belajar_id', request()->sortbydesc)
        ->when(request()->q, function($query){
            $query->where('nm_mata_evaluasi', 'ILIKE', '%' . request()->q . '%');
            $query->orWhereHas('pembelajaran', function($query){
                $query->whereHas('guru', function($query){
                    $query->where('nama', 'ILIKE', '%' . request()->q . '%');
                });
            });
        })->paginate(request()->per_page);
        return response()->json(['status' => 'success', 'data' => $data]);        
    }
    public function erapor(){
        $user = auth()->user();
        $semester = Semester::find(request()->semester_id);
        $data_sync = [
            'username_dapo'		=> $user->email,
            'password_dapo'		=> $user->password,
            'npsn'				=> $user->sekolah->npsn,
            'tahun_ajaran_id'	=> $semester->tahun_ajaran_id,
            'semester_id'		=> $semester->semester_id,
            'sekolah_id'		=> $user->sekolah->sekolah_id,
            'kirim'              => TRUE,
        ];
        $response = NULL;
        try {
            $response = http_client('status', $data_sync);
        } catch (\Exception $e){
            $response = [
                'status' => 200,
                'error' => TRUE,
                'message' => $e->getMessage(),
            ];
        }
        $last_sync = SyncLog::where('user_id', request()->user_id)->orderBy('created_at', 'DESC')->first();
        $table_sync = [];
        $jumlah = 0;
        foreach(table_sync() as $table){
            $count = get_table($table, request()->sekolah_id, substr(request()->semester_id, 0, 4), request()->semester_id, 1);
            $jumlah += $count;
            if($count){
                $table_sync[] = [
                    'data' => nama_table($table),
                    'count' => $count,
                ];
            }
        }
        $data = [
            'last_sync' => ($last_sync) ? $last_sync->updated_at->translatedFormat('d F Y H:i:s') : '-',
            'table_sync' => $table_sync,
            'jumlah' => $jumlah,
            'response' => $response,
        ];
        return response()->json($data);
    }
    public function kirim_data(){
        foreach(table_sync() as $sync){
            Artisan::call('kirim:erapor', [
                'table' => $sync,
                'sekolah_id' => request()->sekolah_id,
                'tahun_ajaran_id' => substr(request()->semester_id, 0, 4),
                'semester_id' => request()->semester_id,
                'akses' => 1,
                'user_id' => request()->user_id,
            ]);
        }
        $data = [
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Pengiriman data e-Rapor berhasil',
        ];
        return response()->json($data);
    }
    public function nilai_dapodik(){
        $url_dapodik = get_setting('url_dapodik', request()->sekolah_id);
        $token_dapodik = get_setting('token_dapodik', request()->sekolah_id);
        $body = NULL;
        try {
            if($url_dapodik && $token_dapodik){
                $response = Http::withToken($token_dapodik)->retry(3, 100)->get($url_dapodik.'/WebService/getSekolah?npsn='.request()->npsn.'&semester_id='.request()->semester_id);
                if($response->object()){
                    $body = $response->object();
                } else {
                    $body = get_string_between($response->body(), '{', '}');
                    $body = json_decode('{'.$body.'}');
                }
            }
        } catch (\Throwable $th) {
            $body = ['message' => $th->getMessage()];
        }
        $data = [
            'url_dapodik' => $url_dapodik,
            'token_dapodik' => $token_dapodik,
            'rombel_erapor' => [],
            'rombel_dapodik' => [],
            'matev_dapodik' => [],
            'matev_erapor' => [],
            'nilai_dapodik' => [],
            'nilai_erapor' => [],
            'dapodik' => $body,
        ];
        return response()->json($data);
    }
    public function cek_koneksi(){
        request()->validate(
            [
                'url_dapodik' => 'required|url',
                'token_dapodik' => 'required',
            ],
            [
                'url_dapodik.required' => 'URL Dapodik tidak boleh kosong',
                'url_dapodik.url' => 'URL Dapodik tidak valid',
                'token_dapodik.required' => 'Token Dapodik  tidak boleh kosong',
            ]
        );
        $response = NULL;
        try {
            $response = Http::withToken(request()->token_dapodik)->retry(3, 100)->get(request()->url_dapodik.'/WebService/getSekolah?npsn='.request()->npsn.'&semester_id='.request()->semester_id);
        } catch (\Exception $e){
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => $e->getMessage(),
            ];
            return response()->json($data);
        }
        if($response){
            if($response->successful()){
                if($response->object()){
                    $body = $response->object();
                    $success = TRUE;
                    $message = NULL;
                } else {
                    $body = get_string_between($response->body(), '{', '}');
                    $body = json_decode('{'.$body.'}');
                    $success = $body->success;
                    $message = $body->message;
                }
                if($success){
                    Setting::updateOrCreate(
                        [
                            'key' => 'url_dapodik',
                            'sekolah_id' => request()->sekolah_id,
                        ],
                        [
                            'value' => request()->url_dapodik,
                        ]
                    );
                    Setting::updateOrCreate(
                        [
                            'key' => 'token_dapodik',
                            'sekolah_id' => request()->sekolah_id,
                        ],
                        [
                            'value' => request()->token_dapodik,
                        ]
                    );
                }
                $data = [
                    'color' => ($success) ? 'success' : 'error',
                    'title' => ($success) ? 'Berhasil' : 'Gagal!',
                    'text' => ($success) ? 'Koneksi Web Services Dapodik berhasil!' : $message,
                    'status' => $response->status(),
                    'body' => $body,
                    'url' => request()->url_dapodik.'/WebService/getSekolah?npsn='.request()->npsn.'&semester_id='.request()->semester_id,
                ];
            } else {
                $data = [
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Gagal terkoneksi ke Web Services Dapodik. Silahkan periksa kembali isian Anda!',
                    'status' => $response->status(),
                    'response' => $response->body(),
                    'url' => request()->url_dapodik.'/WebService/getSekolah?npsn='.request()->npsn.'&semester_id='.request()->semester_id,
                ];
            }
        }
        return response()->json($data);
    }
    public function synchronizer(){
        set_time_limit(0);
        $rawJson = request()->json;
        $items = json_decode(prepare_receive($rawJson));
        if (request()->table === 'cek_patch') {
            return $this->cekPatchFromSynchronizer();
        }
        if (request()->table === 'update_admin') {
            return $this->updateAdminFromSynchronizer($items);
        }
        if (request()->table === 'list_matev_pending') {
            return $this->listMatevPendingFromSynchronizer($items);
        }
        if (request()->table === 'export_nilai_rombel') {
            return $this->exportNilaiRombelFromSynchronizer($items);
        }
        if (request()->table === 'mark_matev_terkirim') {
            return $this->markMatevTerkirimFromSynchronizer($items);
        }
        if (!empty($rawJson) && !is_array($items) && !is_object($items)) {
            return response()->json([
                'processed' => 0,
                'errors'    => [],
                'message'   => 'Payload JSON tidak valid atau gagal didekode oleh server e-Rapor.',
            ], 422);
        }
        $function = 'simpan_'.str_replace('-', '_', request()->table);
        $result = [];
        $errors = [];
        if(is_array($items)){
            foreach($items as $k => $item){
                try {
                    $result[] = $function($item);
                } catch (\Throwable $e) {
                    $nama = is_object($item) ? ($item->nama ?? ('Item #' . $k)) : ($item['nama'] ?? ('Item #' . $k));
                    $nisn = is_object($item) ? ($item->nisn ?? '-') : ($item['nisn'] ?? '-');
                    $errors[] = [
                        'index' => $k,
                        'nama'  => $nama,
                        'nisn'  => $nisn,
                        'error' => $e->getMessage(),
                    ];
                    \Log::error('synchronizer ['.(request()->table).'] error on item '.$k.': '.$e->getMessage());
                }
            }
        }
        return response()->json([
            'processed' => count($result),
            'errors'    => $errors,
        ]);
    }

    /**
     * Verify X-Api-Key matches payload sekolah_id and exists for the given NPSN.
     * Returns [payload, Sekolah] on success, or a JSON error response on failure.
     */
    private function verifySynchronizerSchoolOwnership($items): array
    {
        $raw = is_array($items) ? ($items[0] ?? null) : $items;
        $payload = $raw ? array_to_object($raw) : null;
        $apiKey = request()->header('X-Api-Key');

        if (!$payload || empty($payload->sekolah_id) || empty($payload->npsn) || $apiKey !== $payload->sekolah_id) {
            return [null, null, response()->json([
                'success' => false,
                'message' => 'Akses ditolak: sekolah_id tidak cocok dengan X-Api-Key.',
            ], 403)];
        }

        $sekolah = Sekolah::where('sekolah_id', $payload->sekolah_id)
            ->where('npsn', $payload->npsn)
            ->first();

        if (!$sekolah) {
            return [null, null, response()->json([
                'success' => false,
                'message' => 'Sekolah dengan NPSN tersebut tidak ditemukan di e-Rapor.',
            ], 404)];
        }

        return [$payload, $sekolah, null];
    }

    /**
     * List active rombels and pending MatevRapor counts for Nilai Relay.
     */
    private function listMatevPendingFromSynchronizer($items)
    {
        [$payload, $sekolah, $errorResponse] = $this->verifySynchronizerSchoolOwnership($items);
        if ($errorResponse) {
            return $errorResponse;
        }

        $semesterId = $payload->semester_id ?? null;
        if (empty($semesterId)) {
            return response()->json([
                'success' => false,
                'message' => 'semester_id wajib diisi.',
            ], 422);
        }

        $rombels = RombonganBelajar::where('sekolah_id', $sekolah->sekolah_id)
            ->where('semester_id', $semesterId)
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get(['rombongan_belajar_id', 'nama', 'tingkat', 'jenis_rombel']);

        $rombelIds = $rombels->pluck('rombongan_belajar_id')->all();
        $matevCounts = [];
        $pembelajaranCounts = [];
        $pklRombelIds = [];
        $pklTingkatMap = [];

        if (count($rombelIds)) {
            $rows = MatevRapor::whereIn('rombongan_belajar_id', $rombelIds)
                ->selectRaw('rombongan_belajar_id, COUNT(*) as total_matev, SUM(CASE WHEN COALESCE(status, 0) = 1 THEN 1 ELSE 0 END) as sent_matev')
                ->groupBy('rombongan_belajar_id')
                ->get();
            foreach ($rows as $row) {
                $matevCounts[$row->rombongan_belajar_id] = [
                    'total' => (int) $row->total_matev,
                    'sent' => (int) $row->sent_matev,
                ];
            }

            $pembelajaranRows = Pembelajaran::with('mata_pelajaran')
                ->whereIn('rombongan_belajar_id', $rombelIds)
                ->get(['rombongan_belajar_id', 'mata_pelajaran_id', 'kelompok_id', 'no_urut', 'induk_pembelajaran_id', 'nama_mata_pelajaran']);

            $rombelById = $rombels->keyBy('rombongan_belajar_id');
            foreach ($pembelajaranRows as $pb) {
                $rid = $pb->rombongan_belajar_id;
                if (!is_null($pb->kelompok_id) && !is_null($pb->no_urut) && is_null($pb->induk_pembelajaran_id)) {
                    $pembelajaranCounts[$rid] = ($pembelajaranCounts[$rid] ?? 0) + 1;
                }

                $mapelNama = strtolower((string) ($pb->nama_mata_pelajaran ?: ($pb->mata_pelajaran->nama ?? '')));
                $isPklPb = ((int) $pb->mata_pelajaran_id === 800001000)
                    || !is_null($pb->induk_pembelajaran_id)
                    || str_contains($mapelNama, 'praktik kerja lapangan')
                    || str_contains($mapelNama, 'pkl');

                if ($isPklPb) {
                    $pklRombelIds[$rid] = true;
                    $rombelObj = $rombelById->get($rid);
                    if ($rombelObj && in_array((int) $rombelObj->jenis_rombel, [1, 8, 9], true)) {
                        $pklTingkatMap[(string) $rombelObj->tingkat] = true;
                    }
                }
            }
        }

        $data = $rombels->map(function ($rombel) use ($matevCounts, $pembelajaranCounts, $pklRombelIds, $pklTingkatMap) {
            $rid = $rombel->rombongan_belajar_id;
            $counts = $matevCounts[$rid] ?? ['total' => 0, 'sent' => 0];
            $pbCount = $pembelajaranCounts[$rid] ?? 0;
            $isPklRombel = !empty($pklRombelIds[$rid]);
            $isMatpelPilihan = ((int) $rombel->jenis_rombel === 16);
            $hasPklOnTingkat = !empty($pklTingkatMap[(string) $rombel->tingkat]);
            $pklSkipReason = ($isMatpelPilihan && $hasPklOnTingkat && $counts['total'] === 0 && $pbCount === 0)
                ? 'Semester PKL (Matpel Pilihan kosong)'
                : null;

            return [
                'rombongan_belajar_id' => $rid,
                'nama' => $rombel->nama,
                'tingkat' => $rombel->tingkat,
                'jenis_rombel' => (int) $rombel->jenis_rombel,
                'pembelajaran_count' => $pbCount,
                'total_matev' => $counts['total'],
                'sent_matev' => $counts['sent'],
                'pending_matev' => max(0, $counts['total'] - $counts['sent']),
                'is_pkl_rombel' => $isPklRombel,
                'pkl_skip_reason' => $pklSkipReason,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'rombels' => $data,
        ]);
    }

    /**
     * Export MatevRapor and student final grades for a single rombel for Nilai Relay.
     */
    private function exportNilaiRombelFromSynchronizer($items)
    {
        [$payload, $sekolah, $errorResponse] = $this->verifySynchronizerSchoolOwnership($items);
        if ($errorResponse) {
            return $errorResponse;
        }

        $rombelId = $payload->rombongan_belajar_id ?? null;
        if (empty($rombelId)) {
            return response()->json([
                'success' => false,
                'message' => 'rombongan_belajar_id wajib diisi.',
            ], 422);
        }

        $rombel = RombonganBelajar::where('rombongan_belajar_id', $rombelId)
            ->where('sekolah_id', $sekolah->sekolah_id)
            ->first();

        if (!$rombel) {
            return response()->json([
                'success' => false,
                'message' => 'Rombel tidak ditemukan untuk sekolah ini.',
            ], 404);
        }

        if (MatevRapor::where('rombongan_belajar_id', $rombelId)->count() === 0) {
            $this->createMatev($rombelId);
        }

        $matevList = MatevRapor::with(['pembelajaran' => function ($query) {
            $query->with(['all_nilai_akhir_pengetahuan', 'all_nilai_akhir_kurmer']);
        }])->where('rombongan_belajar_id', $rombelId)->get();

        $exported = [];
        foreach ($matevList as $matev) {
            $matevPayload = $matev->toArray();
            unset($matevPayload['status'], $matevPayload['pembelajaran']);
            $matevPayload['nm_mata_evaluasi'] = Str::limit($matev->nm_mata_evaluasi, 40);

            $nilaiRows = [];
            if ($matev->pembelajaran) {
                $source = $matev->pembelajaran->all_nilai_akhir_pengetahuan->count()
                    ? $matev->pembelajaran->all_nilai_akhir_pengetahuan
                    : $matev->pembelajaran->all_nilai_akhir_kurmer;
                foreach ($source as $nilaiAkhir) {
                    $nilaiRows[] = [
                        'nilai_id' => $nilaiAkhir->nilai_akhir_id,
                        'id_evaluasi' => $matev->id_evaluasi,
                        'anggota_rombel_id' => $nilaiAkhir->anggota_rombel_id,
                        'nilai_kognitif_angka' => $nilaiAkhir->nilai,
                    ];
                }
            }

            $exported[] = [
                'id_evaluasi' => $matev->id_evaluasi,
                'nm_mata_evaluasi' => $matevPayload['nm_mata_evaluasi'],
                'status' => (int) ($matev->status ?? 0),
                'matev' => $matevPayload,
                'nilai' => $nilaiRows,
            ];
        }

        return response()->json([
            'success' => true,
            'rombongan_belajar_id' => $rombelId,
            'nama_rombel' => $rombel->nama,
            'matev_list' => $exported,
        ]);
    }

    /**
     * Mark MatevRapor records as sent (status = 1) after local Dapodik push succeeds.
     */
    private function markMatevTerkirimFromSynchronizer($items)
    {
        [$payload, $sekolah, $errorResponse] = $this->verifySynchronizerSchoolOwnership($items);
        if ($errorResponse) {
            return $errorResponse;
        }

        $rombelId = $payload->rombongan_belajar_id ?? null;
        $idEvaluasiList = is_array($payload->id_evaluasi_list ?? null) ? $payload->id_evaluasi_list : [];
        if (empty($rombelId) || !count($idEvaluasiList)) {
            return response()->json([
                'success' => false,
                'message' => 'rombongan_belajar_id dan id_evaluasi_list wajib diisi.',
            ], 422);
        }

        $rombel = RombonganBelajar::where('rombongan_belajar_id', $rombelId)
            ->where('sekolah_id', $sekolah->sekolah_id)
            ->first();

        if (!$rombel) {
            return response()->json([
                'success' => false,
                'message' => 'Rombel tidak ditemukan untuk sekolah ini.',
            ], 404);
        }

        $updated = MatevRapor::where('rombongan_belajar_id', $rombelId)
            ->whereIn('id_evaluasi', $idEvaluasiList)
            ->update(['status' => 1]);

        return response()->json([
            'success' => true,
            'updated' => $updated,
        ]);
    }

    /**
     * Return patch version and supported Synchronizer capabilities.
     */
    private function cekPatchFromSynchronizer()
    {
        return response()->json([
            'success' => true,
            'patch_version' => '2026-12-10',
            'capabilities' => [
                'cek_count',
                'cek_patch',
                'update_admin',
                'list_matev_pending',
                'export_nilai_rombel',
                'mark_matev_terkirim',
                'nullable_pembelajaran_guru',
            ],
        ]);
    }

    /**
     * Update the school Administrator email & password from Synchronizer.
     * Protected by auth.apikey + strict X-Api-Key/NPSN ownership checks.
     */
    private function updateAdminFromSynchronizer($items)
    {
        try {
            [$payload, $sekolah, $errorResponse] = $this->verifySynchronizerSchoolOwnership($items);
        if ($errorResponse) {
            return $errorResponse;
        }

        $email = strtolower(trim((string) ($payload->email ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json([
                'success' => false,
                'message' => 'Format email operator Dapodik tidak valid.',
            ], 422);
        }

        $password = (string) ($payload->password ?? '');
        if ($password === '') {
            return response()->json([
                'success' => false,
                'message' => 'Password operator Dapodik tidak ditemukan.',
            ], 422);
        }
        $password = $this->normalizeDapodikPasswordHash($password);

        $adminUser = User::where('sekolah_id', $sekolah->sekolah_id)
            ->whereHas('roles', function ($q) {
                $q->where('name', 'admin');
            })
            ->first();

        if (!$adminUser) {
            $adminUser = User::where('sekolah_id', $sekolah->sekolah_id)
                ->where('name', 'Administrator')
                ->first();
        }

        if (!$adminUser) {
            $adminUser = User::where('sekolah_id', $sekolah->sekolah_id)
                ->where('email', $email)
                ->first();
        }

        $emailTaken = User::where('email', $email)
            ->when($adminUser, fn ($q) => $q->where('user_id', '!=', $adminUser->user_id))
            ->where(function ($q) use ($sekolah) {
                $q->where('sekolah_id', '!=', $sekolah->sekolah_id)
                  ->orWhere('sekolah_id', $sekolah->sekolah_id);
            })
            ->exists();

        if ($emailTaken) {
            return response()->json([
                'success' => false,
                'message' => 'Email tersebut sudah digunakan oleh akun lain di e-Rapor.',
            ], 422);
        }

        if (!$adminUser) {
            $adminUser = User::create([
                'sekolah_id' => $sekolah->sekolah_id,
                'name' => 'Administrator',
                'email' => $email,
                'password' => $password,
                'last_sync' => now(),
            ]);
            $adminRole = Role::where('name', 'admin')->first();
            $semester = Semester::where('periode_aktif', 1)->first();
            if ($adminRole && $semester) {
                $team = Team::updateOrCreate([
                    'name' => $semester->nama,
                    'display_name' => $semester->nama,
                    'description' => $semester->nama,
                ]);
                $adminUser->addRole($adminRole, $team);
            }
        } else {
            $adminUser->email = $email;
            $adminUser->password = $password;
            $adminUser->last_sync = now();
            $adminUser->save();
        }

            return response()->json([
                'success' => true,
                'email' => $email,
                'message' => 'Akun Administrator e-Rapor berhasil diperbarui ke ' . $email . '.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan internal saat memperbarui akun Administrator e-Rapor: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Normalize Dapodik bcrypt prefix ($2b$/$2a$) to $2y$ so Laravel's 'hashed' cast
     * recognizes it via Hash::isHashed() and does not double-hash the password.
     */
    private function normalizeDapodikPasswordHash(string $password): string
    {
        if (str_starts_with($password, '$2b$') || str_starts_with($password, '$2a$')) {
            return '$2y$' . substr($password, 4);
        }

        return $password;
    }

    public function register(){
        $data = $this->create_user(request()->sekolah);
        return response()->json($data);
    }
    private function create_user($data){
        $data = array_to_object($data);
        $email = $data->pengguna->username;
        $password = $this->normalizeDapodikPasswordHash((string) $data->pengguna->password);
        $set_data = $data;
        $bentuk_pendidikan = config('erapor.bentuk_pendidikan');
        $allowed = FALSE;
        if($bentuk_pendidikan){
            if(in_array($set_data->bentuk_pendidikan_id, $bentuk_pendidikan)){
                $allowed = TRUE;
            }
        }
        if($allowed){
            $get_kode_wilayah = $set_data->wilayah;
            $kode_wilayah = $set_data->kode_wilayah;
            $kecamatan = '-';
            $kabupaten = '-';
            $provinsi = '-';
            if($get_kode_wilayah){
                $kode_wilayah = $get_kode_wilayah->kode_wilayah;
                if($get_kode_wilayah->parrent_recursive){
                    $kecamatan = $get_kode_wilayah->parrent_recursive->nama;
                    if($get_kode_wilayah->parrent_recursive->parrent_recursive){
                        $kabupaten = $get_kode_wilayah->parrent_recursive->parrent_recursive->nama;
                        if($get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive){
                            $provinsi = $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->nama;
                            MstWilayah::updateOrCreate(
                                [
                                    'kode_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->kode_wilayah,
                                ],
                                [
                                    'nama' => $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->nama,
                                    'id_level_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->id_level_wilayah,
                                    'mst_kode_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->mst_kode_wilayah,
                                    'negara_id' => $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->negara_id,
                                    'last_sync' => now(),
                                ]
                            );
                        }
                        MstWilayah::updateOrCreate(
                            [
                                'kode_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->kode_wilayah,
                            ],
                            [
                                'nama' => $get_kode_wilayah->parrent_recursive->parrent_recursive->nama,
                                'id_level_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->id_level_wilayah,
                                'mst_kode_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->mst_kode_wilayah,
                                'negara_id' => $get_kode_wilayah->parrent_recursive->parrent_recursive->negara_id,
                                'last_sync' => now(),
                            ]
                        );
                    }
                    MstWilayah::updateOrCreate(
                        [
                            'kode_wilayah' => $get_kode_wilayah->parrent_recursive->kode_wilayah,
                        ],
                        [
                            'nama' => $get_kode_wilayah->parrent_recursive->nama,
                            'id_level_wilayah' => $get_kode_wilayah->parrent_recursive->id_level_wilayah,
                            'mst_kode_wilayah' => $get_kode_wilayah->parrent_recursive->mst_kode_wilayah,
                            'negara_id' => $get_kode_wilayah->parrent_recursive->negara_id,
                            'last_sync' => now(),
                        ]
                    );
                }
                MstWilayah::updateOrCreate(
                    [
                        'kode_wilayah' => $get_kode_wilayah->kode_wilayah,
                    ],
                    [
                        'nama' => $get_kode_wilayah->nama,
                        'id_level_wilayah' => $get_kode_wilayah->id_level_wilayah,
                        'mst_kode_wilayah' => $get_kode_wilayah->mst_kode_wilayah,
                        'negara_id' => $get_kode_wilayah->negara_id,
                        'last_sync' => now(),
                    ]
                );
            }
            $sekolah = Sekolah::updateOrCreate(
                ['sekolah_id' => $set_data->sekolah_id],
                [
                    'npsn' 					=> $set_data->npsn,
                    'nss' 					=> $set_data->nss,
                    'nama' 					=> $set_data->nama,
                    'alamat' 				=> $set_data->alamat_jalan,
                    'desa_kelurahan'		=> $set_data->desa_kelurahan,
                    'kode_wilayah'			=> $kode_wilayah,
                    'kecamatan' 			=> $kecamatan,
                    'kabupaten' 			=> $kabupaten,
                    'provinsi' 				=> $provinsi,
                    'kode_pos' 				=> $set_data->kode_pos,
                    'lintang' 				=> $set_data->lintang,
                    'bujur' 				=> $set_data->bujur,
                    'no_telp' 				=> $set_data->nomor_telepon,
                    'no_fax' 				=> $set_data->nomor_fax,
                    'email' 				=> $set_data->email,
                    'website' 				=> $set_data->website,
                    'status_sekolah'		=> $set_data->status_sekolah,
                    'bentuk_pendidikan_id'  => $set_data->bentuk_pendidikan_id,
                    'last_sync'				=> now(),
                ]
            );
            $semester = Semester::where('periode_aktif', 1)->first();
            $user = User::create([
                'sekolah_id' => $sekolah->sekolah_id,
                'name' => 'Administrator',
                'email' => $email,
                'password' => $password,
                'last_sync'	=> now(),
            ]);
            $adminRole = Role::where('name', 'admin')->first();
            $team = Team::updateOrCreate([
                'name' => $semester->nama,
                'display_name' => $semester->nama,
                'description' => $semester->nama,
            ]);
            $user->addRole($adminRole, $team);
            $output = [
                'icon' => 'tabler-check',
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'URL e-Rapor SMK v8 berhasil disimpan',
            ]; 
        } else {
            $output = [
                'color' => 'error',
                'icon' => 'tabler-xbox-x',
                'title' => 'Gagal!',
                'text' => 'Sekolah tidak ditemukan',
            ];
        }
        return $output;
    }
}
