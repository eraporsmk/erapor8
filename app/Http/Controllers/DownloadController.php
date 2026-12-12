<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\RombonganBelajar;
use App\Models\Pembelajaran;
use App\Models\KompetensiDasar;
use App\Models\CapaianPembelajaran;
use App\Models\PesertaDidik;
use App\Models\TujuanPembelajaran;
use App\Models\Semester;
use App\Models\User;
use App\Exports\TemplateTp;
use App\Exports\TemplateSumatifLingkupMateri;
use App\Exports\TemplateSumatifAkhirSemester;
use App\Exports\TemplateNilaiAkhir;
use App\Exports\LeggerNilaiKurmerExport;
use App\Exports\LeggerNilaiBulkExport;
use App\Exports\LeggerAkhirExport;
use App\Exports\LeggerAkhirBulkExport;
use Maatwebsite\Excel\Facades\Excel;
use Rap2hpoutre\FastExcel\FastExcel;
use Hash;

class DownloadController extends Controller
{
    public function template_tp(){
        if(request()->route('id')){
			$rombongan_belajar = RombonganBelajar::find(request()->route('rombongan_belajar_id'));
			$pembelajaran = Pembelajaran::find(request()->route('pembelajaran_id'));
			if(Str::isUuid(request()->route('id'))){
				$kd = KompetensiDasar::find(request()->route('id'));
				$nama_file = 'Template TP Mata Pelajaran ' . $pembelajaran->nama_mata_pelajaran . ' Kelas '.$rombongan_belajar->nama;
				$nama_file = clean($nama_file);
				$nama_file = $nama_file . '.xlsx';
				return (new TemplateTp)->query(request()->route('id'), $pembelajaran, $rombongan_belajar)->download($nama_file);
			} else {
				$cp = CapaianPembelajaran::with(['pembelajaran'])->find(request()->route('id'));
				$nama_file = 'Template TP Mata Pelajaran ' . $pembelajaran->nama_mata_pelajaran. ' Kelas '.$rombongan_belajar->nama;
				$nama_file = clean($nama_file);
				$nama_file = $nama_file . '.xlsx';
				return (new TemplateTp)->query(request()->route('id'), $pembelajaran, $rombongan_belajar)->download($nama_file);
			}
		} else {
			echo 'Akses tidak sah!';
		}
    }
	public function template_sumatif_lingkup_materi($pembelajaran_id){
		$pembelajaran = Pembelajaran::with('rombongan_belajar')->find($pembelajaran_id);
		$get_mapel_agama = filter_agama_siswa($pembelajaran->pembelajaran_id, $pembelajaran->rombongan_belajar_id);
		$data_siswa = PesertaDidik::where(function($query) use ($get_mapel_agama){
			if($get_mapel_agama){
				$query->where('agama_id', $get_mapel_agama);
			}
		})->withWhereHas('anggota_rombel', function($query) use ($pembelajaran){
			$query->where('rombongan_belajar_id', $pembelajaran->rombongan_belajar_id);
			$query->with(['nilai_tp' => function($query) use ($pembelajaran){
				$query->where('pembelajaran_id', $pembelajaran->pembelajaran_id);
			}]);
		})->orderByRaw('LOWER(nama) ASC')->get();
		$data_tp = TujuanPembelajaran::where(function($query) use ($pembelajaran){
			$query->whereHas('tp_mapel', function($query) use ($pembelajaran){
				$query->where('tp_mapel.pembelajaran_id', $pembelajaran->pembelajaran_id);
			});
		})->orderBy('created_at')->get();
		$file = clean('template-nilai-sumatif-lingkup-materi-'.$pembelajaran->nama_mata_pelajaran.'-kelas-'.$pembelajaran->rombongan_belajar->nama);
		$data = [
			'pembelajaran' => $pembelajaran,
			'data_siswa' => $data_siswa,
			'data_tp' => $data_tp,
			'file' => $file,
		];
		return (new TemplateSumatifLingkupMateri($data))->download($file.'.xlsx');
	}
	public function template_sumatif_akhir_semester($pembelajaran_id){
		$pembelajaran = Pembelajaran::with('rombongan_belajar')->find($pembelajaran_id);
		$get_mapel_agama = filter_agama_siswa($pembelajaran->pembelajaran_id, $pembelajaran->rombongan_belajar_id);
        $data_siswa = PesertaDidik::where(function($query) use ($get_mapel_agama){
			if($get_mapel_agama){
				$query->where('agama_id', $get_mapel_agama);
			}
		})->withWhereHas('anggota_rombel', function($query) use ($pembelajaran){
			$query->where('rombongan_belajar_id', $pembelajaran->rombongan_belajar_id);
			$query->with(['nilai_sumatif' => function($query) use ($pembelajaran){
				$query->where('pembelajaran_id', $pembelajaran->pembelajaran_id);
			}]);
		})->orderByRaw('LOWER(nama) ASC')->get();
		$file = clean('template-nilai-sumatif-akhir-semester-'.$pembelajaran->nama_mata_pelajaran.'-kelas-'.$pembelajaran->rombongan_belajar->nama);
		$data = [
			'pembelajaran' => $pembelajaran,
			'data_siswa' => $data_siswa,
			'file' => $file,
		];
		return (new TemplateSumatifAkhirSemester($data))->download($file.'.xlsx');
	}
	private function wherehas($query, $merdeka){
        if($merdeka){
            $query->whereHas('tp', function($query){
                $query->whereHas('cp', function($query){
                    $query->whereHas('pembelajaran', function($query){
                        $query->where('pembelajaran_id', request()->route('pembelajaran_id'));
                    });
                });
            });
        } else {
            $query->whereHas('kd', function($query){
                $query->whereHas('pembelajaran', function($query){
                    $query->where('pembelajaran_id', request()->route('pembelajaran_id'));
                });
            });
        }
    }
	public function template_nilai_akhir(){
		if(request()->route('pembelajaran_id')){
			$pembelajaran = Pembelajaran::with([
				'rombongan_belajar' => function($query){
					$query->select('rombongan_belajar_id', 'nama', 'kurikulum_id');
					$query->with(['kurikulum' => function($query){
						$query->select('kurikulum_id', 'nama_kurikulum');
					}]);
				},
			])->find(request()->route('pembelajaran_id'));
			$merdeka = merdeka($pembelajaran->rombongan_belajar->kurikulum->nama_kurikulum);
			$kompetensi_id = ($merdeka) ? 4 : 1;
			if($pembelajaran->mata_pelajaran_id !='800001000'){
				$sub_mapel = Pembelajaran::where(function($query) use ($pembelajaran){
					$query->where('induk_pembelajaran_id', $pembelajaran->pembelajaran_id);
					$query->whereNotNull('kelompok_id');
					$query->whereNotNull('no_urut');
				})->get();
				if($sub_mapel->count()){
					$kompetensi_id = 99;
				}
			}
			$get_mapel_agama = filter_agama_siswa($pembelajaran->pembelajaran_id, $pembelajaran->rombongan_belajar_id);
			$data_siswa = PesertaDidik::where(function($query) use ($get_mapel_agama){
				if($get_mapel_agama){
					$query->where('agama_id', $get_mapel_agama);
				}
			})->withWhereHas('anggota_rombel', function($query) use ($merdeka, $kompetensi_id){
				$query->withWhereHas('rombongan_belajar', function($query){
					$query->whereHas('mapel', function($query){
						$query->where('pembelajaran_id', request()->route('pembelajaran_id'));
					});
				});
				$query->with([
					'nilai_akhir_mapel' => function($query) use ($merdeka, $kompetensi_id){
						$query->where('kompetensi_id', $kompetensi_id);
						$query->where('pembelajaran_id', request()->route('pembelajaran_id'));
					},
					'tp_nilai' => function($query) use ($merdeka){
						$this->wherehas($query, $merdeka);
					}
				]);
			})->orderByRaw('LOWER(nama) ASC')->get();
			$data_tp = TujuanPembelajaran::where(function($query){
				$query->whereHas('tp_mapel', function($query){
					$query->where('tp_mapel.pembelajaran_id', request()->route('pembelajaran_id'));
				});
			})->orderBy('created_at')->get();
			$nama_file = 'Template Nilai Akhir Mata Pelajaran ' . $pembelajaran->nama_mata_pelajaran. ' Kelas '.$pembelajaran->rombongan_belajar->nama;
			$nama_file = clean($nama_file);
			$data = [
				'data_siswa' => $data_siswa, 
				'data_tp' => $data_tp, 
				'pembelajaran' => $pembelajaran,
			];
			if($data_tp->count() == 0){
				echo 'Tidak ada TP untuk mata pelajaran ini.';
				exit;
			}
			$export = new TemplateNilaiAkhir($data);
			return Excel::download($export, $nama_file . '.xlsx');
		} else {
			echo 'Akses tidak sah!';
		}
	}
	public function unduh_leger_nilai_kurmer(){
        $rombongan_belajar = RombonganBelajar::find(request()->route('rombongan_belajar_id'));
		$merdeka = merdeka($rombongan_belajar->kurikulum->nama_kurikulum);
		$nama_file = 'Leger Nilai Akhir Kelas ' . $rombongan_belajar->nama;
		$nama_file = clean($nama_file);
		$nama_file = $nama_file . '.xlsx';
		return (new LeggerNilaiKurmerExport)->query([
			'rombongan_belajar' => $rombongan_belajar, 
			'rombongan_belajar_id' => request()->route('rombongan_belajar_id'), 
			'merdeka' => $merdeka,
			'sekolah_id' => request()->route('sekolah_id'),
			'semester_id' => request()->route('semester_id'),
		])->download($nama_file);
    }
	public function unduh_leger_nilai_bulk_semua($sekolah_id, $semester_id){
		$semester = Semester::find($semester_id);
		$nama_file = 'Leger-Nilai-Semua-Kelas-' . clean($semester->nama) . '.xlsx';
		return Excel::download(new LeggerNilaiBulkExport($sekolah_id, $semester_id), $nama_file);
	}
	public function unduh_leger_nilai_akhir($rombongan_belajar_id, $sekolah_id, $semester_id){
		$rombongan_belajar = RombonganBelajar::findOrFail($rombongan_belajar_id);
		$nama_file = clean('Leger Nilai Akhir Kelas 10-12 ' . $rombongan_belajar->nama) . '.xlsx';
		return Excel::download(new LeggerAkhirExport($rombongan_belajar_id, $sekolah_id, $semester_id), $nama_file);
	}
	public function unduh_leger_nilai_akhir_bulk($sekolah_id, $semester_id){
		$semester = Semester::find($semester_id);
		$nama_file = 'Leger-Nilai-Akhir-Semua-Kelas-12-' . clean($semester->nama) . '.xlsx';
		return Excel::download(new LeggerAkhirBulkExport($sekolah_id, $semester_id), $nama_file);
	}
	public function pengguna($data, $sekolah_id, $semester_id){
		abort_unless(in_array($data, ['ptk', 'pd'], true), 404);
		$semester = Semester::find($semester_id);
		abort_if(!$semester, 404);

		User::ensureDefaultPasswordColumn();
		@set_time_limit(0);

		$users = User::select('user_id', 'name', 'email', 'password', 'default_password', 'is_default_password')
			->where(function($query) use ($semester, $sekolah_id, $data){
				if($data == 'ptk'){
					$query->whereHasRole(['guru', 'tu'], $semester->nama);
				} else {
					$query->whereHasRole(['siswa'], $semester->nama);
				}
				$query->where('sekolah_id', $sekolah_id);
			})
			->orderBy('name')
			->get();

		$output = [];
		foreach($users as $user){
			$password = null;
			if ($user->is_default_password === true) {
				$password = $user->default_password;
			} elseif ($user->is_default_password === null) {
				$isDefault = !empty($user->default_password)
					&& !empty($user->password)
					&& Hash::check($user->default_password, $user->password);
				if ($isDefault) {
					$password = $user->default_password;
				}
				User::where('user_id', $user->user_id)->update(['is_default_password' => $isDefault]);
			}

			$output[] = [
				'nama' => $user->name,
				'email' => $user->email,
				'password' => $password,
			];
		}
		return (new FastExcel($output))->download('pengguna-'.$data.'.xlsx');
	}
}
