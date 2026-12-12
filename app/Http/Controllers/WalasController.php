<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\BudayaKerja;
use App\Models\PesertaDidik;
use App\Models\RombonganBelajar;
use App\Models\CatatanBudayaKerja;
use App\Models\Dudi;
use App\Models\Prakerin;
use App\Models\Absensi;
use App\Models\RombelEmpatTahun;
use App\Models\KenaikanKelas;
use App\Models\Pembelajaran;
use App\Models\CatatanWali;
use App\Services\LegerAkhirService;

class WalasController extends Controller
{
    public function index(){
        $function = str_replace('-', '_', request()->aksi);
        $data = $this->{$function}();
        return response()->json($data);
    }
    public function save(){
        $aksi = str_replace('-', '_', request()->aksi);
        $function = 'simpan_'.$aksi;
        $data = $this->{$function}();
        return response()->json($data);
    }
    private function getRombel(){
        return RombonganBelajar::with(['kurikulum', 'rombel_empat_tahun'])->where(function($query){
            if(request()->pilihan){
                $query->where('jenis_rombel', 16);
            } else {
                $query->where('jenis_rombel', 1);
            }
            $query->where('guru_id', request()->guru_id);
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
        })->first();
    }
    private function catatan_sikap(){
        $budaya_kerja = BudayaKerja::with(['elemen_budaya_kerja'])->get();
        $rombel = $this->getRombel();
        $data_siswa = ($rombel) ? PesertaDidik::withWhereHas('anggota_rombel', function($query) use ($rombel){
            $query->where('rombongan_belajar_id', $rombel->rombongan_belajar_id);
            $query->with([
                'nilai_budaya_kerja_guru' => function($query){
                    $query->with(['guru', 'budaya_kerja', 'elemen_budaya_kerja']);
                    $query->orderBy('budaya_kerja_id');
                    $query->orderBy('elemen_id');
                },
                'all_catatan_budaya_kerja' => function($query){
                    $query->whereNotNull('budaya_kerja_id');
                }
            ]);
        })->orderByRaw('LOWER(nama) ASC')->get() : NULL;
        $data = [
            'rombel' => $rombel,
            'merdeka' => ($rombel) ? merdeka($rombel->kurikulum->nama_kurikulum) : FALSE,
            'data_siswa' => $data_siswa,
            'budaya_kerja' => $budaya_kerja,
        ];
        return $data;
    }
    private function simpan_catatan_sikap(){
        $insert = 0;
        foreach(request()->uraian_sikap as $uuid => $uraian_sikap){
            $segments = Str::of($uuid)->split('/[\s#]+/');
            $anggota_rombel_id = $segments->first();
            $budaya_kerja_id = $segments->last();
            if($uraian_sikap){
                $insert++;
                CatatanBudayaKerja::updateOrCreate(
                    [
                        'sekolah_id' => request()->sekolah_id,
                        'anggota_rombel_id' => $anggota_rombel_id,
                        'budaya_kerja_id' => $budaya_kerja_id,
                    ],
                    [
                        'catatan' => $uraian_sikap,
                        'last_sync' => now(),
                    ]
                );
            }
        }
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'Catatan Sikap berhasil disimpan',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Catatan Sikap gagal disimpan. Silahkan coba beberapa saat lagi!',
            ];
        }
        return $data;
    }
    private function callback_anggota_rombel($nama_dudi = NULL){
        return function($query) use ($nama_dudi){
            if(request()->rombongan_belajar_id){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            } else {
                $query->whereHas('rombongan_belajar', function($query){
                    $query->where('semester_id', request()->semester_id);
                    $query->where('sekolah_id', request()->sekolah_id);
                    $query->where('guru_id', request()->guru_id);
                    $query->where('jenis_rombel', 1);
                });
            }
            $query->with(['single_prakerin' => function($query) use ($nama_dudi){
                if($nama_dudi){
                    $query->where('mitra_prakerin', $nama_dudi);
                }
            }]);
        };
    }
    private function praktik_kerja_lapangan(){
        $rombel = $this->getRombel();
        $tingkat = '';
        $tingkat_allowed = 0;
        $semester_allowed = TRUE;
        $allowed = FALSE;
        $nama_kurikulum = '';
        $data_dudi = [];
        $merdeka = FALSE;
        $notif = NULL;
        if($rombel){
            $merdeka = merdeka($rombel->kurikulum->nama_kurikulum);
            $tingkat = $rombel->tingkat;
            if(Str::contains($rombel->kurikulum->nama_kurikulum, '2013')){
                $tingkat_allowed = 11;
            } elseif($merdeka){
                $tingkat_allowed = 12;
                if(request()->semester_id >= 20222){
                    $semester_allowed = FALSE;
                }
                /*
                if(Str::substr(request()->semester_id, 4, 1) == 2){
                    $semester_allowed = FALSE;
                }
                */
            }
            $tingkat = $tingkat_allowed;
            if($rombel->tingkat >= $tingkat_allowed && $semester_allowed){
                $allowed = TRUE;
                $data_dudi = Dudi::where('sekolah_id', request()->sekolah_id)->withWhereHas('akt_pd', function($query){
                    $query->withWhereHas('anggota_akt_pd', function($query){
                        $query->withWhereHas('siswa', function($query){
                            $query->withWhereHas('anggota_rombel', $this->callback_anggota_rombel());
                        });
                    });
                })->orderBy('nama')->get();
            } else {
                if($merdeka){
                    $notif = 'Kurikulum <strong>'.$rombel->kurikulum->nama_kurikulum.'</strong>, Praktik Kerja Lapangan hanya dapat di entri oleh Pembimbing PKL di menu <strong>Praktik Kerja Lapangan</strong>';
                } else {
                    $notif = 'Kurikulum <strong>'.$rombel->kurikulum->nama_kurikulum.'</strong>, Praktik Kerja Lapangan hanya untuk kelas <strong>11, 12 dan 13</strong>';
                }
            }
            $nama_kurikulum = $rombel->kurikulum->nama_kurikulum;
        }
        $data = [
            'tingkat_allowed' => $tingkat_allowed,
            'semester_allowed' => $semester_allowed,
            'allowed' => $allowed,
            'tingkat' => $tingkat,
            'nama_kurikulum' => $nama_kurikulum,
            'data_dudi' => $data_dudi,
            'merdeka' => $merdeka,
            'notif' => $notif,
        ];
        return $data;
    }
    public function get_data(){
        $aksi = str_replace('-', '_', request()->data);
        $function = 'get_'.$aksi;
        $data = $this->{$function}();
        return response()->json($data);
    }
    private function get_anggota_pkl(){
        $dudi = Dudi::find(request()->dudi_id);
        $callback_anggota_rombel = $this->callback_anggota_rombel($dudi->nama);
        $callback_anggota_akt_pd = function($query){
            $query->whereHas('akt_pd', function($query){
                $query->whereHas('dudi', function($query){
                    $query->where('dudi.dudi_id', request()->dudi_id);
                });
            });
        };
        $data_siswa = PesertaDidik::withWhereHas('anggota_akt_pd', $callback_anggota_akt_pd)->withWhereHas('anggota_rombel', $callback_anggota_rombel)->orderByRaw('LOWER(nama) ASC')->get();
        $data = [
            'dudi' => $dudi,
            'data_siswa' => $data_siswa,
        ];
        return $data;
    }
    public function simpan_praktik_kerja_lapangan(){
        $insert = 0;
        request()->validate(
            [
                'lokasi_prakerin.*' => 'required',
                'lama_prakerin.*' => 'required',
                'skala.*' => 'required',
                'keterangan_prakerin.*' => 'required',
            ],
            [
                'lokasi_prakerin.*.required' => 'Lokasi Prakerin tidak boleh kosong!',
                'lama_prakerin.*.required' => 'Lama Prakerin tidak boleh kosong!',
                'skala.*.required' => 'Skala tidak boleh kosong!',
                'keterangan_prakerin.*.required' => 'Keterangan tidak boleh kosong!',
            ],
        );
        $dudi = Dudi::find(request()->dudi_id);
        $anggota_id = [];
        foreach(request()->lokasi_prakerin as $anggota_rombel_id => $lokasi_prakerin){
            if(isset(request()->lama_prakerin[$anggota_rombel_id]) && isset(request()->lama_prakerin[$anggota_rombel_id]) && isset(request()->keterangan_prakerin[$anggota_rombel_id])){
                $anggota_id[] = $anggota_rombel_id;
                $insert++;
                Prakerin::updateOrCreate(
                    [
                        'anggota_rombel_id' => $anggota_rombel_id,
                        'sekolah_id' => request()->sekolah_id,
                        'mitra_prakerin' => $dudi->nama,
                    ],
                    [
                        'lokasi_prakerin' => $lokasi_prakerin,
                        'lama_prakerin' => request()->lama_prakerin[$anggota_rombel_id],
                        'skala' => request()->skala[$anggota_rombel_id],
                        'keterangan_prakerin' => request()->keterangan_prakerin[$anggota_rombel_id],
                        'last_sync'	=> now(),
                    ]
                );
            }
        }
        Prakerin::where(function($query) use ($dudi, $anggota_id){
            $query->where('sekolah_id', request()->sekolah_id);
            $query->where('mitra_prakerin', $dudi->nama);
            $query->whereNotIn('anggota_rombel_id', $anggota_id);
        })->delete();
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'Data berhasil disimpan',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Data gagal disimpan. Silahkan coba beberapa saat lagi!',
            ];
        }
        return $data;
    }
    public function ketidakhadiran(){
        $data_siswa = PesertaDidik::withWhereHas('anggota_rombel', function($query){
            $query->whereHas('rombongan_belajar', function($query){
                $query->where('jenis_rombel', 1);
                $query->where('semester_id', request()->semester_id);
                $query->where('sekolah_id', request()->sekolah_id);
                $query->where('guru_id', request()->guru_id);
            });
            $query->with(['absensi']);
        })->orderByRaw('LOWER(nama) ASC')->get();
        $data = [
            'data_siswa' => $data_siswa,
        ];
        return $data;
    }
    public function simpan_ketidakhadiran(){
        // Isian harus bilangan bulat 0-366. Dulu teks apa pun dikirim ke kolom integer → SQL error 500 (mis. "33E0").
        // Angka seperti "33E0"/"5.0" dibulatkan; selain angka ditolak SEBELUM ada yang disimpan.
        $angka = function($v){
            if(is_null($v) || trim((string) $v) === ''){
                return 0;
            }
            return is_numeric($v) && $v >= 0 && $v <= 366 ? (int) round((float) $v) : null;
        };
        $salah = 0;
        foreach(['sakit', 'izin', 'alpa'] as $jenis){
            foreach((array) request()->{$jenis} as $v){
                if($angka($v) === null){
                    $salah++;
                }
            }
        }
        if($salah){
            return [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => $salah.' isian Sakit/Izin/Alpa bukan angka 0-366. Perbaiki lalu simpan lagi. Tidak ada data yang disimpan.',
            ];
        }
        $insert = 0;
        foreach((array) request()->sakit as $anggota_rombel_id => $sakit){
            if(!Str::isUuid((string) $anggota_rombel_id)){
                continue;
            }
            $insert++;
            Absensi::updateOrCreate(
				[
                    'anggota_rombel_id' => $anggota_rombel_id
                ],
				[
					'sekolah_id' => request()->sekolah_id,
					'sakit' 	=> $angka(request()->sakit[$anggota_rombel_id] ?? null),
					'izin'		=> $angka(request()->izin[$anggota_rombel_id] ?? null),
					'alpa'		=> $angka(request()->alpa[$anggota_rombel_id] ?? null),
					'last_sync'	=> now(),
				]
			);
        }
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'Data berhasil disimpan',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Data gagal disimpan. Silahkan coba beberapa saat lagi!',
            ];
        }
        return $data;
    }
    public function nilai_ekskul(){
        $data_siswa = PesertaDidik::withWhereHas('anggota_rombel', function($query){
            $query->whereHas('rombongan_belajar', function($query){
                $query->where('jenis_rombel', 1);
                $query->where('semester_id', request()->semester_id);
                $query->where('sekolah_id', request()->sekolah_id);
                $query->where('guru_id', request()->guru_id);
            });
            $query->withWhereHas('anggota_ekskul', function($query){
                $query->whereHas('rombongan_belajar', function($query){
                    $query->where('sekolah_id', request()->sekolah_id);
                    $query->where('semester_id', request()->semester_id);
                    $query->where('jenis_rombel', 51);
                });
                $query->with([
                    'rombongan_belajar' => function($query){
                        $query->where('sekolah_id', request()->sekolah_id);
                        $query->where('semester_id', request()->semester_id);
                        $query->where('jenis_rombel', 51);
                        $query->with(['kelas_ekskul' => function($query){
                            $query->with('guru');
                        }]);
                    },
                    'single_nilai_ekstrakurikuler'
                ]);
            });
        })->orderByRaw('LOWER(nama) ASC')->get();
        $data = [
            'data_siswa' => $data_siswa,
        ];
        return $data;
    }
    private function opsi_naik(){
        return [
            [
                'value' => NULL,
                'title' => '== Pilih Status Kenaikan =='
            ],
            [
                'value' => 1,
                'title' => 'Naik Ke Kelas'
            ],
            [
                'value' => 2,
                'title' => 'Tidak Naik'
            ],
        ];
    }
    private function opsi_lulus(){
        return [
            [
                'value' => NULL,
                'title' => '== Pilih Status Kelulusan =='
            ],
            [
                'value' => 3,
                'title' => 'Lulus'
            ],
            [
                'value' => 4,
                'title' => 'Tidak Lulus'
            ],
        ];
    }
    public function kenaikan_kelas(){
        $rombel = $this->getRombel();
        $options = $this->opsi_naik();
        $rombel_4_tahun = RombelEmpatTahun::with(['rombongan_belajar'])->where('sekolah_id', request()->sekolah_id)->where('semester_id', request()->semester_id)->get();
        if($rombel->tingkat >= 12 || $rombel->tingkat == 12 && !$rombel->rombel_empat_tahun){
            $options = $this->opsi_lulus();
        }
        $jurusan_sp_id = [];
        foreach($rombel_4_tahun as $r4){
            $jurusan_sp_id[] = $r4->rombongan_belajar->jurusan_sp_id;
        }
        if($rombel->tingkat == 12 && in_array($rombel->jurusan_sp_id, $jurusan_sp_id)){
            $options = $this->opsi_naik();
        }
        $data_siswa = PesertaDidik::withWhereHas('anggota_rombel', function($query){
            $query->whereHas('rombongan_belajar', function($query){
                $query->where('jenis_rombel', 1);
                $query->where('semester_id', request()->semester_id);
                $query->where('sekolah_id', request()->sekolah_id);
                $query->where('guru_id', request()->guru_id);
            });
            $query->with(['single_kenaikan_kelas']);
        })->orderByRaw('LOWER(nama) ASC')->get();
        $data = [
            'data_siswa' => $data_siswa,
            'options' => $options,
            'rombel' => $rombel,
            'rombel_4_tahun' => $rombel_4_tahun,
            'in_array' => in_array($rombel->jurusan_sp_id, $jurusan_sp_id),
        ];
        return $data;
    }
    public function simpan_kenaikan_kelas(){
        $insert = 0;
        foreach(array_filter(request()->status) as $anggota_rombel_id => $status){
            $insert++;
            KenaikanKelas::updateOrCreate(
                [
                    'anggota_rombel_id' => $anggota_rombel_id,
                ],
                [
                    'sekolah_id' => request()->sekolah_id,
                    'rombongan_belajar_id' => request()->rombongan_belajar_id[$anggota_rombel_id] ?? request()->id_rombel,
                    'status' => $status,
                    'nama_kelas' => request()->nama_kelas[$anggota_rombel_id],
                    'last_sync' => now(),
                ]
            );
        }
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'Data berhasil disimpan',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Data gagal disimpan. Silahkan coba beberapa saat lagi!',
            ];
        }
        return $data;
    }
    public function cetak_rapor(){
        $rombel = $this->getRombel();
        $data_siswa = PesertaDidik::withWhereHas('anggota_rombel', function($query){
            $query->whereHas('rombongan_belajar', function($query){
                $query->where('jenis_rombel', 1);
                $query->where('semester_id', request()->semester_id);
                $query->where('sekolah_id', request()->sekolah_id);
                $query->where('guru_id', request()->guru_id);
            });
        })->orderByRaw('LOWER(nama) ASC')->get();
        $data = [
            'merdeka' => ($rombel) ? merdeka($rombel->kurikulum->nama_kurikulum) : FALSE,
            'data_siswa' => $data_siswa,
            'nama_rombel' => $rombel?->nama, // nama berkas ZIP "Unduh semua"
            'rapor_pts' => config('erapor.rapor_pts'),
            'is_ppa' => is_ppa($rombel->semester_id),
            'is_new_ppa' => is_new_ppa($rombel->semester_id),
            'rombongan_belajar_id' => $rombel ? $rombel->rombongan_belajar_id : null,
        ];
        return $data;
    }
    public function unduh_legger(){
        $rombel = $this->getRombel();
        $data_siswa = PesertaDidik::withWhereHas('anggota_rombel', function($query){
            $query->with(['absensi']);
            $query->whereHas('rombongan_belajar', function($query){
                if(request()->pilihan){
                    $query->where('jenis_rombel', 16);
                } else {
                    $query->where('jenis_rombel', 1);
                }
                $query->where('semester_id', request()->semester_id);
                $query->where('sekolah_id', request()->sekolah_id);
                $query->where('guru_id', request()->guru_id);
            });
        })->with(['anggota_pilihan' => function($query) use ($rombel){
            $query->where('semester_id', request()->semester_id);
            $query->whereHas('rombongan_belajar', function($query) use ($rombel){
                //$query->where('jenis_rombel', 16);
                $query->where('jurusan_id', $rombel->jurusan_id);
            });
        }])->orderByRaw('LOWER(nama) ASC')->get();
        $pembelajaran = Pembelajaran::withWhereHas('rombongan_belajar', function($query){
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
            $query->where('guru_id', request()->guru_id);
            if(request()->pilihan){
                $query->where('jenis_rombel', 16);
            } else {
                $query->where('jenis_rombel', 1);
            }
        })->with([
            'all_nilai_akhir_kurmer',
            'all_nilai_akhir_pengetahuan',
            'all_nilai_akhir_keterampilan'
        ])->where(function($query){
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->whereNull('induk_pembelajaran_id');
        })->orderBy('kelompok_id', 'asc')->orderBy('no_urut', 'asc')->get();
        $data = [
            'merdeka' => ($rombel) ? merdeka($rombel->kurikulum->nama_kurikulum) : FALSE,
            'rombel' => $rombel,
            'data_siswa' => $data_siswa,
            'pembelajaran' => $pembelajaran,
            'is_ppa' => is_ppa($rombel->semester_id),
            'is_new_ppa' => is_new_ppa($rombel->semester_id),
        ];
        return $data;
    }
    public function unduh_legger_akhir(){
        $rombel = $this->getRombel();
        if (! $rombel || (int) $rombel->tingkat !== 12) {
            return [
                'rombel' => $rombel,
                'tahun_ajaran' => '-',
                'semesters' => [],
                'max_semester_count' => 0,
                'mapel_list' => [],
                'siswa_list' => [],
            ];
        }

        return app(LegerAkhirService::class)->getLeggerAkhir(
            $rombel->rombongan_belajar_id,
            request()->sekolah_id,
            request()->semester_id
        );
    }
    private function kokurikuler(){
        $rombel = $this->getRombel();
        $data_siswa = ($rombel) ? PesertaDidik::withWhereHas('anggota_rombel', function($query) use ($rombel){
            $query->where('rombongan_belajar_id', $rombel->rombongan_belajar_id);
            $query->with('kokurikuler');
        })->orderByRaw('LOWER(nama) ASC')->get() : NULL;
        $data = [
            'rombel' => $rombel,
            'merdeka' => ($rombel) ? merdeka($rombel->kurikulum->nama_kurikulum) : FALSE,
            'data_siswa' => $data_siswa,
            'is_new_ppa' => is_new_ppa($rombel->semester_id),
        ];
        return $data;
    }
    private function catatan_walas(){
        $rombel = $this->getRombel();
        $data_siswa = ($rombel) ? PesertaDidik::withWhereHas('anggota_rombel', function($query) use ($rombel){
            $query->where('rombongan_belajar_id', $rombel->rombongan_belajar_id);
            $query->with('catatan_walas');
        })->orderByRaw('LOWER(nama) ASC')->get() : NULL;
        $data = [
            'rombel' => $rombel,
            'merdeka' => ($rombel) ? merdeka($rombel->kurikulum->nama_kurikulum) : FALSE,
            'data_siswa' => $data_siswa,
            'is_new_ppa' => is_new_ppa($rombel->semester_id),
        ];
        return $data;
    }
    private function simpan_kokurikuler(){
        $insert = 0;
        foreach(array_filter(request()->uraian_deskripsi) as $anggota_rombel_id => $uraian_deskripsi){
            $insert++;
            CatatanWali::updateOrCreate(
                [
                    'anggota_rombel_id' => $anggota_rombel_id,
                    'type' => 'kokurikuler',
                ],
                [
                    'sekolah_id' => request()->sekolah_id,
                    'uraian_deskripsi' => $uraian_deskripsi,
                    'last_sync' => now(),
                ]
            );
        }
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'Data berhasil disimpan',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Data gagal disimpan. Silahkan coba beberapa saat lagi!',
            ];
        }
        return $data;
    }
    private function simpan_catatan_walas(){
        $insert = 0;
        foreach(array_filter(request()->uraian_deskripsi) as $anggota_rombel_id => $uraian_deskripsi){
            $insert++;
            CatatanWali::updateOrCreate(
                [
                    'anggota_rombel_id' => $anggota_rombel_id,
                    'type' => 'catatan_walas',
                ],
                [
                    'sekolah_id' => request()->sekolah_id,
                    'uraian_deskripsi' => $uraian_deskripsi,
                    'last_sync' => now(),
                ]
            );
        }
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'Data berhasil disimpan',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Data gagal disimpan. Silahkan coba beberapa saat lagi!',
            ];
        }
        return $data;
    }
}
