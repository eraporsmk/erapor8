<?php

namespace App\Http\Controllers;
set_time_limit(0);
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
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
    /** Jumlah data per commit: cepat (sedikit commit) dan progres tetap tersimpan bila koneksi putus di tengah. */
    private const SINKRON_PER_COMMIT = 200;

    /**
     * Terima satu kiriman data dari aplikasi synchronizer dan simpan lewat fungsi simpan_{table} (functions.php).
     *
     * Dulu satu data error (mis. ekskul tanpa pembina) menghentikan seluruh kiriman: data sesudahnya tidak pernah
     * tersimpan. Kini setiap data disimpan dalam savepoint sendiri: yang gagal dibatalkan & dilaporkan, sisanya tetap
     * masuk. Data yang dilewati (mis. rombel belum disinkron) juga dilaporkan. Kunci respons `json` tetap seperti dulu.
     */
    public function synchronizer(){
        $items = json_decode(prepare_receive(request()->json));
        $tabel = str_replace('-', '_', (string) request()->table);
        $function = 'simpan_'.$tabel;
        // Hanya fungsi simpan_* untuk satu data (bukan sembarang fungsi yang kebetulan berawalan simpan_).
        if(!preg_match('/^[a-z0-9_]+$/', $tabel) || !function_exists($function)
            || (new \ReflectionFunction($function))->getNumberOfRequiredParameters() !== 1){
            return response()->json(['message' => 'Jenis data sinkron tidak dikenal: '.$tabel], 422);
        }
        $items = is_array($items) ? $items : [];
        $berhasil = 0;
        $gagal = [];
        sinkron_lupakan();
        sinkron_ambil_lewati();
        foreach(array_chunk($items, self::SINKRON_PER_COMMIT, true) as $potongan){
            DB::beginTransaction();
            try {
                foreach($potongan as $urutan => $item){
                    try {
                        DB::transaction(function() use ($function, $item){
                            $function($item);
                        });
                        $berhasil++;
                    } catch (\Throwable $e) {
                        sinkron_lupakan(); // yang "sudah disimpan" di data ini ikut dibatalkan
                        $gagal[] = [
                            'urutan' => $urutan,
                            'data' => $this->identitasDataSinkron($item),
                            'pesan' => Str::limit(preg_replace('/\s+/', ' ', $e->getMessage()), 300),
                        ];
                    }
                }
                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack(0);
                throw $e;
            }
        }
        $lewati = sinkron_ambil_lewati();
        $hasil = [
            'tabel' => $tabel,
            'jumlah' => count($items),
            'berhasil' => $berhasil,
            'gagal' => count($gagal),
            'dilewati' => count($lewati),
            'rincian_gagal' => array_slice($gagal, 0, 50),
            'rincian_dilewati' => array_slice($lewati, 0, 50),
        ];
        if($gagal || $lewati){
            Log::warning('Sinkron '.$tabel.': '.count($gagal).' gagal, '.count($lewati).' dilewati dari '.count($items).' data', [
                'gagal' => array_slice($gagal, 0, 20),
                'dilewati' => array_slice($lewati, 0, 20),
            ]);
        }
        $data = [
            'json' => $items,
            'hasil' => $hasil,
        ];
        if($gagal){
            // Tetap status galat seperti dulu supaya synchronizer menampilkannya, tetapi data lain SUDAH tersimpan.
            $data['message'] = 'Sinkron '.$tabel.': '.count($gagal).' dari '.count($items).' data gagal disimpan (data lainnya tetap tersimpan). Pertama: '.$gagal[0]['pesan'];
            return response()->json($data, 500);
        }
        return response()->json($data);
    }
    /** Penanda singkat sebuah data sinkron untuk laporan gagal (ID & nama bila ada). */
    private function identitasDataSinkron($item): array {
        $item = (array) $item;
        $kunci = ['peserta_didik_id', 'ptk_id', 'pembelajaran_id', 'anggota_rombel_id', 'rombongan_belajar_id',
            'id_kelas_ekskul', 'dudi_id', 'nama', 'nm_ekskul', 'nama_mata_pelajaran'];
        return array_filter(array_intersect_key($item, array_flip($kunci)), 'is_scalar');
    }
    /**
     * Registrasi sekolah dari aplikasi sinkron Dapodik (mis. erapor-sync) ke e-Rapor yang baru di-install.
     *
     * Endpoint ini tanpa login, jadi dibatasi:
     * - e-Rapor masih kosong (belum ada sekolah) → sekolah & admin dibuat;
     * - sekolah yang sama sudah ada tetapi belum punya admin (registrasi sebelumnya terputus) → admin dibuat;
     * - sekolah yang sama sudah punya admin → tidak mengubah apa pun (password admin TIDAK ditimpa);
     * - sekolah lain → ditolak (satu e-Rapor untuk satu sekolah).
     * Semua langkah dalam satu transaksi: gagal di tengah jalan → tidak ada sisa data setengah jadi.
     */
    public function register(){
        try {
            $data = DB::transaction(fn() => $this->create_user(request()->sekolah));
        } catch (\Throwable $e) {
            Log::error('Registrasi sekolah gagal', ['pesan' => $e->getMessage()]);
            $data = $this->hasilRegistrasi(false, 'Registrasi gagal: '.Str::limit($e->getMessage(), 300));
        }
        return response()->json($data);
    }
    private function hasilRegistrasi(bool $berhasil, string $pesan): array {
        return [
            'icon' => $berhasil ? 'tabler-check' : 'tabler-xbox-x',
            'color' => $berhasil ? 'success' : 'error',
            'title' => $berhasil ? 'Berhasil!' : 'Gagal!',
            'text' => $pesan,
        ];
    }
    /**
     * Password admin dari Dapodik (man_akses.pengguna) sudah berupa hash bcrypt "$2b$…". Laravel tidak mengenali
     * awalan $2b$ sehingga cast 'hashed' di model User meng-hash-nya LAGI → admin tidak bisa login. Awalan $2a$/$2b$
     * diubah ke $2y$ (isi hash sama, password_verify tetap cocok); bila bukan hash, dianggap password biasa.
     */
    private function hashPasswordDapodik(?string $password): ?string {
        if(!$password){
            return NULL;
        }
        if(preg_match('/^\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}$/', $password)){
            return '$2y$'.substr($password, 4);
        }
        return Hash::make($password);
    }
    private function create_user($data){
        $data = array_to_object($data);
        $set_data = $data;
        if(!$set_data || empty($set_data->sekolah_id)){
            return $this->hasilRegistrasi(false, 'Data sekolah tidak dikirim.');
        }
        $bentuk_pendidikan = config('erapor.bentuk_pendidikan') ?: [];
        if(!in_array($set_data->bentuk_pendidikan_id ?? NULL, $bentuk_pendidikan)){
            return $this->hasilRegistrasi(false, 'Jenjang sekolah tidak sesuai untuk e-Rapor ini.');
        }
        $pengguna = $set_data->pengguna ?? NULL;
        $email = strtolower(trim((string) ($pengguna->username ?? '')));
        $hash = $this->hashPasswordDapodik($pengguna->password ?? NULL);
        if(!filter_var($email, FILTER_VALIDATE_EMAIL) || !$hash){
            return $this->hasilRegistrasi(false, 'Akun operator/admin sekolah di Dapodik tidak ditemukan atau emailnya tidak valid.');
        }
        $sekolahLain = Sekolah::where('sekolah_id', '<>', $set_data->sekolah_id)->first();
        if($sekolahLain){
            return $this->hasilRegistrasi(false, 'e-Rapor ini sudah terdaftar untuk sekolah lain ('.$sekolahLain->nama.').');
        }
        $sekolahLama = Sekolah::find($set_data->sekolah_id);
        if($sekolahLama && User::where('sekolah_id', $sekolahLama->sekolah_id)->whereNull('peserta_didik_id')->whereNull('guru_id')->exists()){
            return $this->hasilRegistrasi(true, 'Sekolah sudah terdaftar di e-Rapor. Silakan lanjut kirim data. Login memakai akun admin yang sudah ada.');
        }
        $pemilikEmail = User::where('email', $email)->first();
        if($pemilikEmail && ($pemilikEmail->peserta_didik_id || $pemilikEmail->guru_id)){
            return $this->hasilRegistrasi(false, 'Email '.$email.' sudah dipakai akun guru/siswa di e-Rapor ini.');
        }
        // e-Rapor baru: semester aktif dari data awal bisa sudah lama → samakan dengan tanggal hari ini.
        if(!$sekolahLama || !Semester::where('periode_aktif', 1)->exists()){
            Artisan::call('app:update-smt');
        }
        $semester = Semester::where('periode_aktif', 1)->first();
        if(!$semester){
            return $this->hasilRegistrasi(false, 'Semester aktif belum ada. Jalankan: php artisan app:update-smt');
        }
        $kode_wilayah = $set_data->kode_wilayah ?? NULL;
        $nama_wilayah = [];
        $wilayah = $set_data->wilayah ?? NULL;
        if($wilayah){
            $kode_wilayah = $wilayah->kode_wilayah;
            // kode_wilayah sekolah → kecamatan → kabupaten → provinsi (berantai lewat parrent_recursive)
            for($w = $wilayah; $w; $w = $w->parrent_recursive ?? NULL){
                MstWilayah::updateOrCreate(
                    ['kode_wilayah' => $w->kode_wilayah],
                    [
                        'nama' => $w->nama,
                        'id_level_wilayah' => $w->id_level_wilayah,
                        'mst_kode_wilayah' => $w->mst_kode_wilayah,
                        'negara_id' => $w->negara_id,
                        'last_sync' => now(),
                    ]
                );
                $nama_wilayah[] = $w->nama;
            }
        }
        $sekolah = Sekolah::updateOrCreate(
            ['sekolah_id' => $set_data->sekolah_id],
            [
                'npsn' 					=> $set_data->npsn,
                'nss' 					=> $set_data->nss ?? NULL,
                'nama' 					=> $set_data->nama,
                'alamat' 				=> $set_data->alamat_jalan ?? NULL,
                'desa_kelurahan'		=> $set_data->desa_kelurahan ?? NULL,
                'kode_wilayah'			=> $kode_wilayah,
                'kecamatan' 			=> $nama_wilayah[1] ?? '-',
                'kabupaten' 			=> $nama_wilayah[2] ?? '-',
                'provinsi' 				=> $nama_wilayah[3] ?? '-',
                'kode_pos' 				=> $set_data->kode_pos ?? NULL,
                'lintang' 				=> $set_data->lintang ?? NULL,
                'bujur' 				=> $set_data->bujur ?? NULL,
                'no_telp' 				=> $set_data->nomor_telepon ?? NULL,
                'no_fax' 				=> $set_data->nomor_fax ?? NULL,
                'email' 				=> $set_data->email ?? NULL,
                'website' 				=> $set_data->website ?? NULL,
                'status_sekolah'		=> $set_data->status_sekolah ?? NULL,
                'bentuk_pendidikan_id'  => $set_data->bentuk_pendidikan_id,
                'last_sync'				=> now(),
            ]
        );
        $user = $pemilikEmail ?: new User();
        $user->forceFill([
            'sekolah_id' => $sekolah->sekolah_id,
            'name' => $user->name ?: 'Administrator',
            'email' => $email,
            'password_dapo' => $pengguna->password,
            'last_sync' => now(),
        ]);
        if(!$user->exists){
            $user->password = Str::random(40); // sementara; diganti hash Dapodik di bawah
        }
        $user->save();
        // Simpan hash Dapodik langsung (melewati cast 'hashed') agar tidak di-hash dua kali.
        DB::table('users')->where('user_id', $user->user_id)->update(['password' => $hash]);
        $team = Team::updateOrCreate([
            'name' => $semester->nama,
            'display_name' => $semester->nama,
            'description' => $semester->nama,
        ]);
        if(!$user->hasRole('admin', $team)){
            $user->addRole('admin', $team);
        }
        Log::info('Registrasi sekolah dari aplikasi sinkron', ['sekolah' => $sekolah->nama, 'npsn' => $sekolah->npsn]);
        return $this->hasilRegistrasi(true, 'Registrasi berhasil. Login e-Rapor memakai email & password admin Dapodik ('.$email.'), lalu kirim data dari aplikasi sinkron.');
    }
}
