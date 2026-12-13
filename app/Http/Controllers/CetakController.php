<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\AnggotaRombel;
use App\Models\RencanaUkk;
use App\Models\NilaiUkk;
use App\Models\PaketUkk;
use App\Models\Ptk;
use App\Models\Sekolah;
use App\Models\RombonganBelajar;
use App\Models\BudayaKerja;
use App\Models\RombelEmpatTahun;
use App\Models\Semester;
use App\Models\RencanaBudayaKerja;
use App\Models\OpsiBudayaKerja;
use App\Models\PesertaDidik;
use App\Models\Pembelajaran;
use App\Services\TandaTanganGuru;
use Carbon\Carbon;
use PDF;

class CetakController extends Controller
{
    public function sertifikat($anggota_rombel_id, $rencana_ukk_id){
		$anggota_rombel = AnggotaRombel::with('peserta_didik')->find($anggota_rombel_id);
		$callback = function($query) use ($anggota_rombel_id){
			$query->where('anggota_rombel_id', $anggota_rombel_id);
		};
		$rencana_ukk = RencanaUkk::with('guru_internal')->with(['guru_eksternal' => function($query){
			$query->with('dudi');
		}])->with(['nilai_ukk' => $callback])->find($rencana_ukk_id);
		$count_penilaian_ukk = NilaiUkk::where('peserta_didik_id', $anggota_rombel->peserta_didik_id)->count();
		$data['siswa'] = $anggota_rombel;
		$data['sekolah_id'] = $anggota_rombel->sekolah_id;
		$data['rencana_ukk'] = $rencana_ukk;
		$data['count_penilaian_ukk'] = $count_penilaian_ukk;
		$data['paket'] = PaketUkk::with('jurusan')->with(['unit_ukk' => function($query){
			$query->orderBy('kode_unit');
		}])->find($rencana_ukk->paket_ukk_id);
		$data['asesor'] = Ptk::with('dudi')->find($rencana_ukk->eksternal);
		$data['sekolah'] = Sekolah::with(['kepala_sekolah' => function($query) use ($anggota_rombel){
			$query->where('semester_id', $anggota_rombel->semester_id);
		}])->find($anggota_rombel->sekolah_id);
		$pdf = PDF::loadView('cetak.sertifikat1', $data);
		$pdf->getMpdf()->AddPage('P');
		$rapor_cover= view('cetak.sertifikat2', $data);
		$pdf->getMpdf()->WriteHTML($rapor_cover);
		$general_title = strtoupper($anggota_rombel->peserta_didik->nama);
		return $pdf->stream($general_title.'-SERTIFIKAT.pdf');
	}
	public function rapor_cover(){
		$pd = PesertaDidik::with([
			'kelas' => function($query){
				$query->where('rombongan_belajar.semester_id', request()->route('semester_id'));
				$query->where('jenis_rombel', 1);
				$query->with(['sekolah' => function($query){
					$query->with(['kepala_sekolah' => function($query){
						$query->where('semester_id', semester_id());
					}]);
				}, 'kurikulum', 'wali_kelas']);
			},
			'prakerin' => function($query){
				$query->where('semester_id', request()->route('semester_id'));
			},
			'ekskul' => function($query){
				$query->where('semester_id', request()->route('semester_id'));
				$query->with(['rombongan_belajar' => function($query){
					$query->select('rombongan_belajar_id', 'nama');
				}, 'single_nilai_ekstrakurikuler']);
			},
			'kehadiran' => function($query){
				$query->where('semester_id', request()->route('semester_id'));
			},
			'kokurikuler' => function($query){
				$query->where('semester_id', request()->route('semester_id'));
			},
			'catatan_walas' => function($query){
				$query->where('semester_id', request()->route('semester_id'));
			},
		])->find(request()->route('peserta_didik_id')) ?? abort(response('Siswa tidak ditemukan (mungkin sudah keluar / dihapus saat sinkron Dapodik).', 404));
		$params = [
			'pd' => $pd,
		];
		$pdf = PDF::loadView('cetak.blank', $params, [], [
			'format' => 'A4',
			'margin_left' => 15,
			'margin_right' => 15,
			'margin_top' => 15,
			'margin_bottom' => 15,
			'margin_header' => 5,
			'margin_footer' => 5,
		]);
		$pdf->getMpdf()->defaultfooterfontsize=7;
		$pdf->getMpdf()->defaultfooterline=0;
		$general_title = strtoupper($pd->nama).' - '.$pd->kelas->nama;
		$pdf->getMpdf()->SetFooter($general_title.'|{PAGENO}|Dicetak dari '.config('app.name').' v.'.get_setting('app_version'));
		$rapor_top = view('cetak.rapor_cover', $params);
		$identitas_sekolah = view('cetak.identitas_sekolah', $params);
		$identitas_peserta_didik = view('cetak.identitas_peserta_didik', $params);
		$pdf->getMpdf()->WriteHTML($rapor_top);
		$pdf->getMpdf()->WriteHTML($identitas_sekolah);
		$pdf->getMpdf()->WriteHTML('<pagebreak />');
		$pdf->getMpdf()->WriteHTML($identitas_peserta_didik);
		return $pdf->stream(clean($general_title).'-IDENTITAS.pdf');
	}
	public function rapor_coverOld(Request $request){
		if($request->route('rombongan_belajar_id')){
		} else {
			$get_siswa = AnggotaRombel::with(['peserta_didik' => function($query){
				$query->with(['agama', 'pekerjaan_ayah', 'pekerjaan_ibu', 'pekerjaan_wali', 'wilayah', 'sekolah' => function($query){
					$query->with(['kepala_sekolah' => function($query){
						$query->where('semester_id', semester_id());
					}]);
				}]);
			}])->with(['rombongan_belajar' => function($query){
				$query->with([
					'pembelajaran' => function($query){
						$query->with('kelompok');
						$query->with('nilai_akhir_pengetahuan');
						$query->with('nilai_akhir_keterampilan');
						$query->whereNotNull('kelompok_id');
						$query->orderBy('kelompok_id', 'asc');
						$query->orderBy('no_urut', 'asc');
					},
					'semester',
					'jurusan',
					'kurikulum'
				]);
			}])->find($request->route('anggota_rombel_id'));
			$params = array(
				'get_siswa'	=> $get_siswa,
			);
			$pdf = PDF::loadView('cetak.blank', $params, [], [
				'format' => 'A4',
				'margin_left' => 15,
				'margin_right' => 15,
				'margin_top' => 15,
				'margin_bottom' => 15,
				'margin_header' => 5,
				'margin_footer' => 5,
			]);
			$pdf->getMpdf()->defaultfooterfontsize=7;
			$pdf->getMpdf()->defaultfooterline=0;
			$general_title = $get_siswa->peserta_didik->nama.' - '.$get_siswa->rombongan_belajar->nama;
			$pdf->getMpdf()->SetFooter($general_title.'|{PAGENO}|Dicetak dari '.config('app.name').' v.'.get_setting('app_version'));
			$rapor_top = view('cetak.rapor_top', $params);
			$identitas_sekolah = view('cetak.identitas_sekolah', $params);
			$identitas_peserta_didik = view('cetak.identitas_peserta_didik', $params);
			$pdf->getMpdf()->WriteHTML($rapor_top);
			$pdf->getMpdf()->WriteHTML($identitas_sekolah);
			$pdf->getMpdf()->WriteHTML('<pagebreak />');
			$pdf->getMpdf()->WriteHTML($identitas_peserta_didik);
			return $pdf->stream($general_title.'-IDENTITAS.pdf');
		}
	}
	public function rapor_nilai_akhir(Request $request){
		//header("Content-Type: application/pdf");
		$cari_tingkat_akhir = RombonganBelajar::where('sekolah_id', request()->route('sekolah_id'))->where('semester_id', request()->route('semester_id'))->where('tingkat', 13)->first();
		$get_siswa = AnggotaRombel::with([
			'kehadiran',
			'peserta_didik' => function($query){
				$query->with(['agama', 'wilayah', 'pekerjaan_ayah', 'pekerjaan_ibu', 'pekerjaan_wali', 'sekolah' => function($query){
					$query->with(['kepala_sekolah' => function($query){
						$query->where('semester_id', request()->route('semester_id'));
					}]);
				}]);
			},
			'rombongan_belajar' => function($query){
				$query->where('jenis_rombel', 1);
				$query->with([
					'pembelajaran' => function($query){
						$callback = function($query){
							$query->where('anggota_rombel_id', request()->route('anggota_rombel_id'));
						};
						$query->with([
							'kelompok',
							'nilai_akhir_pengetahuan' => $callback,
							'nilai_akhir_kurmer' => $callback,
							'single_deskripsi_mata_pelajaran' => $callback,
						]);
						$query->whereNull('induk_pembelajaran_id');
						$query->whereNotNull('kelompok_id');
						$query->whereNotNull('no_urut');
						$query->orderBy('kelompok_id', 'asc');
						$query->orderBy('no_urut', 'asc');
					},
					'jurusan',
					'kurikulum',
					'wali_kelas'
				]);
			},
			'kenaikan',
			'all_prakerin',
			'single_catatan_wali',
			'anggota_ekskul' => function($query){
				$query->withWhereHas('rombongan_belajar', function($query){
                    $query->where('sekolah_id', request()->route('sekolah_id'));
                    $query->where('semester_id', request()->route('semester_id'));
                    $query->where('jenis_rombel', 51);
                });
				$query->withWhereHas('single_nilai_ekstrakurikuler');
            },
		])->find($request->route('anggota_rombel_id'));
		$budaya_kerja = BudayaKerja::with(['catatan_budaya_kerja' => function($query){
			$query->where('anggota_rombel_id', request()->route('anggota_rombel_id'));
		}])->get();
		$find_anggota_rombel_pilihan = AnggotaRombel::where(function($query) use ($get_siswa){
			$query->whereHas('rombongan_belajar', function($query) use ($get_siswa){
				$query->where('jenis_rombel', 16);
				$query->where('sekolah_id', request()->route('sekolah_id'));
				$query->where('semester_id', request()->route('semester_id'));
			});
			$query->where('peserta_didik_id', $get_siswa->peserta_didik_id);
		})->with([
			'rombongan_belajar' => function($query) use ($get_siswa){
				$query->where('jenis_rombel', 16);
				$query->where('sekolah_id', request()->route('sekolah_id'));
				$query->where('semester_id', request()->route('semester_id'));
				$query->with([
					'pembelajaran' => function($query) use ($get_siswa){
						$callback = function($query) use ($get_siswa){
							$query->whereHas('anggota_rombel', function($query) use ($get_siswa){
								$query->where('peserta_didik_id', $get_siswa->peserta_didik_id);
								$query->whereHas('rombongan_belajar', function($query){
									$query->where('jenis_rombel', 16);
									$query->where('sekolah_id', request()->route('sekolah_id'));
									$query->where('semester_id', request()->route('semester_id'));
								});
							});
						};
						$query->with([
							'anggota_rombel' => function($query) use ($get_siswa){
								$query->where('peserta_didik_id', $get_siswa->peserta_didik_id);
							},
							'kelompok',
							'nilai_akhir' => $callback,
							'nilai_akhir_pengetahuan' => $callback,
							'nilai_akhir_keterampilan' => $callback,
							'nilai_akhir_pk' => $callback,
							'nilai_akhir_kurmer' => $callback,
							'deskripsi_mata_pelajaran' => $callback,
							'single_deskripsi_mata_pelajaran' => $callback,
						]);
						//$query->whereNull('induk_pembelajaran_id');
						$query->whereNotNull('kelompok_id');
						$query->whereNotNull('no_urut');
						$query->orderBy('kelompok_id', 'asc');
						$query->orderBy('no_urut', 'asc');
					},
				]);
			},
		])->get();
		$tanggal_rapor = get_setting('tanggal_rapor', request()->route('sekolah_id'), request()->route('semester_id'));
		if($get_siswa->rombongan_belajar->semester->semester == 2 && $get_siswa->rombongan_belajar->tingkat >= 12){
			$tanggal_rapor = get_setting('tanggal_rapor_kelas_akhir', request()->route('sekolah_id'), request()->route('semester_id'));
		}
		if($tanggal_rapor) {
            $tanggal_rapor = Carbon::parse($tanggal_rapor)->translatedFormat('d F Y');
        } else {
            $tanggal_rapor = Carbon::now()->translatedFormat('d F Y');
        }
		$rombel_4_tahun = RombelEmpatTahun::with(['rombongan_belajar'])->where('sekolah_id', request()->route('sekolah_id'))->where('semester_id', request()->route('semester_id'))->get();
		$jurusan_sp_id = [];
		$opsi = 'naik';
		$rombel = $get_siswa->rombongan_belajar;
		if($rombel->tingkat >= 12 || $rombel->tingkat == 12 && !$rombel->rombel_empat_tahun){
            $opsi = 'lulus';
        }
        foreach($rombel_4_tahun as $r4){
            $jurusan_sp_id[] = $r4->rombongan_belajar->jurusan_sp_id;
        }
        if($rombel->tingkat == 12 && in_array($rombel->jurusan_sp_id, $jurusan_sp_id)){
            $opsi = 'naik';
        }
		$params = array(
			'budaya_kerja' => $budaya_kerja,
			'get_siswa'	=> $get_siswa,
			'pd' => $get_siswa->peserta_didik,
			'ttd_walas' => app(TandaTanganGuru::class)->cetak($get_siswa->rombongan_belajar->guru_id, $get_siswa->rombongan_belajar->sekolah_id),
			'tanggal_rapor'	=> $tanggal_rapor,
			'cari_tingkat_akhir'	=> $cari_tingkat_akhir,
			'rombel_4_tahun' => $rombel_4_tahun,
			'find_anggota_rombel_pilihan' => $find_anggota_rombel_pilihan,
			'opsi' => $opsi,
		);
		//return view('cetak.rapor_nilai', $params);
		//return view('cetak.rapor_catatan', $params);
		$pdf = PDF::loadView('cetak.blank', $params, [], [
			'mode' => '+aCJK',
			'autoScriptToLang' => true,
			'autoLangToFont' => true,
			'format' => 'A4',
			'margin_left' => 15,
			'margin_right' => 15,
			'margin_top' => 15,
			'margin_bottom' => 15,
			'margin_header' => 5,
			'margin_footer' => 5,
		]);
		$pdf->getMpdf()->defaultfooterfontsize=7;
		$pdf->getMpdf()->defaultfooterline=0;
		$general_title = $get_siswa->peserta_didik->nama;
		$general_title .= ' - ';
		$general_title .= $get_siswa->rombongan_belajar->nama;
		$pdf->getMpdf()->SetFooter($general_title.'|{PAGENO}|Dicetak dari '.config('app.name').' v.'.get_setting('app_version'));
		if(request()->route('semester_id') == 20212){
			$rapor_nilai = view('cetak.rapor_nilai.'.request()->route('semester_id'), $params);
		} else {
			$rapor_nilai = view('cetak.rapor_nilai_akhir', $params);
		}
		$pdf->getMpdf()->WriteHTML($rapor_nilai);
		$pdf->getMpdf()->WriteHTML('<pagebreak />');
		$rapor_catatan = view('cetak.rapor_catatan', $params);
		$pdf->getMpdf()->WriteHTML($rapor_catatan);
		$pdf->getMpdf()->allow_charset_conversion = true;
		return $pdf->stream('RAPOR '.$general_title.'.pdf');
	}
	public function rapor_p5($anggota_rombel_id){
		$get_siswa = AnggotaRombel::with([
			'peserta_didik', 
			'nilai_budaya_kerja',
			'rombongan_belajar.sekolah',
		])->find($anggota_rombel_id);
		$params = array(
			'semester' => Semester::find(request()->route('semester_id')),
			'get_siswa'	=> $get_siswa,
			'rencana_budaya_kerja' => RencanaBudayaKerja::withWhereHas('pembelajaran', function($query){
				$query->has('induk');
			})->where('rombongan_belajar_id', $get_siswa->rombongan_belajar_id)
			->with([
				'aspek_budaya_kerja' => function($query) use ($anggota_rombel_id){
					$query->with([
						'elemen_budaya_kerja' => function($query) use ($anggota_rombel_id){
							$query->with(['nilai_budaya_kerja' => function($query) use ($anggota_rombel_id){
								$query->where('anggota_rombel_id', $anggota_rombel_id);
								$query->whereNotNull('aspek_budaya_kerja_id');
							}]);
						},
						'budaya_kerja',
					]);
				},
				'catatan_budaya_kerja' => function($query) use ($anggota_rombel_id){
					$query->where('anggota_rombel_id', $anggota_rombel_id);
				},
			])->get(),
			'opsi_budaya_kerja' => OpsiBudayaKerja::where('opsi_id', '<>', 1)->orderBy('updated_at', 'ASC')->get(),
			'budaya_kerja' => BudayaKerja::orderBy('budaya_kerja_id')->get(),
		);
		$pdf = PDF::loadView('cetak.blank', $params, [], [
			'format' => 'A4',
			'margin_left' => 15,
			'margin_right' => 15,
			'margin_top' => 15,
			'margin_bottom' => 15,
			'margin_header' => 5,
			'margin_footer' => 5,
		]);
		$pdf->getMpdf()->defaultfooterfontsize=7;
		$pdf->getMpdf()->defaultfooterline=0;
		$general_title = strtoupper($get_siswa->peserta_didik->nama).' - '.$get_siswa->rombongan_belajar->nama;
		$pdf->getMpdf()->SetFooter($general_title.'|{PAGENO}|Dicetak dari '.config('app.name').' v.'.get_setting('app_version'));
		$rapor_p5bk = view('cetak.rapor_p5', $params);
		$pdf->getMpdf()->WriteHTML($rapor_p5bk);
		$pdf->getMpdf()->showImageErrors = true;
		return $pdf->stream($general_title.'-RAPOR-P5.pdf');
	}
	public function rapor_pelengkap(){
		$pd = PesertaDidik::with([
			// Kepala sekolah semester rapor (tabel kasek) untuk kolom tanda tangan Keterangan Pindah Sekolah.
			'sekolah' => function($query){
				$query->with(['kepala_sekolah' => function($query){
					$query->where('semester_id', request()->route('semester_id'));
				}]);
			},
			'anggota_rombel' => function($query){
				$query->with(['prestasi']);
				$query->withWhereHas('rombongan_belajar', function($query){
					$query->where('semester_id', request()->route('semester_id'));
					$query->where('jenis_rombel', 1);
				});
			}
		])->find(request()->route('peserta_didik_id')) ?? abort(response('Siswa tidak ditemukan (mungkin sudah keluar / dihapus saat sinkron Dapodik).', 404));
		$params = [
			'pd' => $pd,
			...$this->kepsekPindahSekolah($pd),
		];
		$pdf = PDF::loadView('cetak.blank', $params, [], [
			'format' => 'A4',
			'margin_left' => 15,
			'margin_right' => 15,
			'margin_top' => 15,
			'margin_bottom' => 15,
			'margin_header' => 5,
			'margin_footer' => 5,
		]);
		$pdf->getMpdf()->defaultfooterfontsize=7;
		$pdf->getMpdf()->defaultfooterline=0;
		$general_title = strtoupper($pd->nama).' - '.$pd->anggota_rombel->rombongan_belajar->nama;
		$pdf->getMpdf()->SetFooter($general_title.'| |Dicetak dari '.config('app.name').' v.'.get_setting('app_version'));
		$rapor_pendukung = view('cetak.rapor_pendukung', $params);
		$pdf->getMpdf()->WriteHTML($rapor_pendukung);
		return $pdf->stream($general_title.'-LAMPIRAN.pdf');
	}
	/**
	 * Kolom tanda tangan Kepala Sekolah di lembar Keterangan Pindah Sekolah (rapor pelengkap).
	 * Diatur Admin di Pengaturan Umum (per sekolah, bawaan MATI = garis kosong untuk diisi tangan):
	 * - pindah_nama_kepsek : tampilkan nama & NIP kepala sekolah semester rapor (tabel kasek)
	 * - pindah_ttd_kepsek  : tampilkan scan TTD kepala sekolah (setting ttd_kepsek semester rapor)
	 */
	private function kepsekPindahSekolah(PesertaDidik $pd): array
	{
		$semester_id = request()->route('semester_id');
		$ttd = get_setting('pindah_ttd_kepsek', $pd->sekolah_id) === '1'
			? get_setting('ttd_kepsek', $pd->sekolah_id, $semester_id)
			: NULL;
		return [
			'kepsek' => get_setting('pindah_nama_kepsek', $pd->sekolah_id) === '1' ? $pd->sekolah?->kepala_sekolah : NULL,
			// Tinggi gambar dipatok 15 mm di Blade (ukuran ttd_tinggi untuk cover terlalu besar: 4 baris tak muat 1 halaman).
			'ttd_kepsek' => ($ttd && is_file(public_path('.'.$ttd))) ? ['path' => public_path('.'.$ttd)] : NULL,
		];
	}
	public function rapor_pkl()
    {
		$pd = PesertaDidik::with([
			'sekolah' => function($query){
				$query->select('sekolah_id', 'nama', 'kabupaten');
			},
			'kelas' => function($query){
				$query->where('rombongan_belajar.semester_id', request()->route('semester_id'));
				$query->where('tingkat', '<>', 0);
				$query->where('jenis_rombel', 1);
				$query->with(['jurusan_sp.jurusan.parent']);
			},
			'pd_pkl' => function($query){
				$query->withWhereHas('praktik_kerja_lapangan', function($query){
					$query->withWhereHas('akt_pd', function($query){
						$query->with('mou');
					});
					$query->where('pkl_id', request()->route('pkl_id'));
				});
			},
			'nilai_pkl' => function($query){
				$query->with(['tp']);
				$query->where('pkl_id', request()->route('pkl_id'));
			},
			'absensi_pkl' => function($query){
				$query->where('pkl_id', request()->route('pkl_id'));
			}
		])->find(request()->route('peserta_didik_id')) ?? abort(response('Siswa tidak ditemukan (mungkin sudah keluar / dihapus saat sinkron Dapodik).', 404));
        $data = [
        	'pd' => $pd,
        ];
		$pdf = PDF::loadView('cetak.rapor-pkl', $data, [], [
			'format' => [210, 330],
			'margin_left' => 15,
			'margin_right' => 15,
			'margin_top' => 15,
			'margin_bottom' => 15,
			'margin_header' => 5,
			'margin_footer' => 5,
		]);
        $pdf->getMpdf()->defaultfooterfontsize=7;
		$pdf->getMpdf()->defaultfooterline=1;
		$pdf->getMpdf()->SetFooter($pd->nama.' - '. $pd->kelas->nama .' |{PAGENO}|Dicetak dari '.config('app.name').' v.'.get_setting('app_version'));
		$general_title = $pd->nama.' - '.$pd->pd_pkl->praktik_kerja_lapangan->dudi->nama_dudi.'-'.Carbon::parse($pd->pd_pkl->praktik_kerja_lapangan->tanggal_selesai)->format('d-m-Y');
		return $pdf->stream(clean($general_title).'.pdf');
        //return $pdf->stream('document.pdf');
    }
	public function rapor_akademik(){
		$pd = PesertaDidik::with([
			'kelas' => function($query){
				$query->where('rombongan_belajar.semester_id', request()->route('semester_id'));
				$query->where('jenis_rombel', 1);
				$query->with(['sekolah' => function($query){
					$query->with(['kepala_sekolah' => function($query){
						$query->where('semester_id', request()->route('semester_id'));
					}]);
				}, 'kurikulum', 'wali_kelas']);
			},
			'prakerin' => function($query){
				$query->where('semester_id', request()->route('semester_id'));
			},
			'ekskul' => function($query){
				$query->where('semester_id', request()->route('semester_id'));
				$query->with(['rombongan_belajar' => function($query){
					$query->select('rombongan_belajar_id', 'nama');
				}, 'single_nilai_ekstrakurikuler']);
			},
			'kehadiran' => function($query){
				$query->where('semester_id', request()->route('semester_id'));
			},
			'kokurikuler' => function($query){
				$query->where('semester_id', request()->route('semester_id'));
			},
			'catatan_walas' => function($query){
				$query->where('semester_id', request()->route('semester_id'));
			},
			'kenaikan' => function($query){
				$query->where('semester_id', request()->route('semester_id'));
			},
		])->find(request()->route('peserta_didik_id')) ?? abort(response('Siswa tidak ditemukan (mungkin sudah keluar / dihapus saat sinkron Dapodik).', 404));
		$pembelajaran = Pembelajaran::where(function($query){
			$query->whereNull('induk_pembelajaran_id');
			$query->whereNotNull('kelompok_id');
			$query->whereNotNull('no_urut');
			$query->whereHas('rombongan_belajar', function($query){
				$query->where('sekolah_id', request()->route('sekolah_id'));
				$query->where('semester_id', request()->route('semester_id'));
				$query->whereHas('anggota_rombel', function($query){
					$query->where('peserta_didik_id', request()->route('peserta_didik_id'));
				});
				$query->whereIn('jenis_rombel', [1, 16]);
			});
		})->with([
			'kelompok',
			'nilai_akhir_pengetahuan' => function($query) use ($pd){
				$query->whereHas('anggota_rombel', function($query) use ($pd){
					$query->where('peserta_didik_id', $pd->peserta_didik_id);
				});
			},
			'nilai_akhir_kurmer' => function($query) use ($pd){
				$query->whereHas('anggota_rombel', function($query) use ($pd){
					$query->where('peserta_didik_id', $pd->peserta_didik_id);
				});
			},
			'single_deskripsi_mata_pelajaran' => function($query) use ($pd){
				$query->whereHas('anggota_rombel', function($query) use ($pd){
					$query->where('peserta_didik_id', $pd->peserta_didik_id);
				});
				$query->where('asal', 0);
			},
		])->orderBy('kelompok_id')->orderBy('no_urut')->get();
		$tanggal_rapor = get_setting('tanggal_rapor', request()->route('sekolah_id'), request()->route('semester_id'));
		if($pd->kelas->semester->semester == 2 && $pd->kelas->tingkat >= 12){
			$tanggal_rapor = get_setting('tanggal_rapor_kelas_akhir', request()->route('sekolah_id'), request()->route('semester_id'));
		}
		if($tanggal_rapor) {
            $tanggal_rapor = Carbon::parse($tanggal_rapor)->translatedFormat('d F Y');
        } else {
            $tanggal_rapor = Carbon::now()->translatedFormat('d F Y');
        }
		$rombel_4_tahun = RombelEmpatTahun::with(['rombongan_belajar'])->where(function($query){
			$query->where('sekolah_id', request()->route('sekolah_id'));
			$query->where('semester_id', request()->route('semester_id'));
		})->get();
		$jurusan_sp_id = [];
		foreach($rombel_4_tahun as $r4){
            $jurusan_sp_id[] = $r4->rombongan_belajar->jurusan_sp_id;
        }
        $opsi = 'naik';
		$rombel = $pd->kelas;
		if($rombel->tingkat >= 12 || $rombel->tingkat == 12 && !$rombel->rombel_empat_tahun){
            $opsi = 'lulus';
        }
        if($rombel->tingkat == 12 && in_array($rombel->jurusan_sp_id, $jurusan_sp_id)){
            $opsi = 'naik';
        }
		$params = array(
			'pd'	=> $pd,
			'set_pembelajaran' => $pembelajaran,
			'tanggal_rapor' => $tanggal_rapor,
			'opsi' => $opsi,
			'ttd_walas' => app(TandaTanganGuru::class)->cetak($pd->kelas->guru_id, $pd->kelas->sekolah_id),
		);
		$pdf = PDF::loadView('cetak.blank', $params, [], [
			'format' => 'A4',
			'margin_left' => 15,
			'margin_right' => 15,
			'margin_top' => 15,
			'margin_bottom' => 15,
			'margin_header' => 5,
			'margin_footer' => 5,
		]);
		$pdf->getMpdf()->defaultfooterfontsize=7;
		$pdf->getMpdf()->defaultfooterline=0;
		$general_title = strtoupper($pd->nama).' - '.$pd->kelas->nama;
		$pdf->getMpdf()->SetFooter($general_title.'|{PAGENO}|Dicetak dari '.config('app.name').' v.'.get_setting('app_version'));
		$rapor_akademik = view('cetak.rapor-akademik', $params);
		$pdf->getMpdf()->WriteHTML($rapor_akademik);
		$pdf->getMpdf()->WriteHTML('<pagebreak />');
		$rapor_catatan = view('cetak.rapor_lampiran', $params);
		$pdf->getMpdf()->WriteHTML($rapor_catatan);
		$pdf->getMpdf()->allow_charset_conversion = true;
		return $pdf->stream(clean($general_title).'-RAPOR-AKADEMIK.pdf');
	}
	public function rapor_akademik_old(Request $request){
		//header("Content-Type: application/pdf");
		$cari_tingkat_akhir = RombonganBelajar::where('sekolah_id', request()->route('sekolah_id'))->where('semester_id', request()->route('semester_id'))->where('tingkat', 13)->first();
		$get_siswa = AnggotaRombel::with([
			'kehadiran',
			'peserta_didik' => function($query){
				$query->with(['agama', 'wilayah', 'pekerjaan_ayah', 'pekerjaan_ibu', 'pekerjaan_wali', 'sekolah' => function($query){
					$query->with(['kepala_sekolah' => function($query){
						$query->where('semester_id', request()->route('semester_id'));
					}]);
				}]);
			},
			'rombongan_belajar' => function($query){
				$query->where('jenis_rombel', 1);
				$query->with([
					'pembelajaran' => function($query){
						$callback = function($query){
							$query->where('anggota_rombel_id', request()->route('anggota_rombel_id'));
						};
						$query->with([
							'kelompok',
							'nilai_akhir_pengetahuan' => $callback,
							'nilai_akhir_kurmer' => $callback,
							'single_deskripsi_mata_pelajaran' => $callback,
						]);
						$query->whereNull('induk_pembelajaran_id');
						$query->whereNotNull('kelompok_id');
						$query->whereNotNull('no_urut');
						$query->orderBy('kelompok_id', 'asc');
						$query->orderBy('no_urut', 'asc');
					},
					'jurusan',
					'kurikulum',
					'wali_kelas'
				]);
			},
			'kokurikuler',
			'catatan_walas',
			'kenaikan',
			'all_prakerin',
			'single_catatan_wali',
			'anggota_ekskul' => function($query){
				$query->withWhereHas('rombongan_belajar', function($query){
                    $query->where('sekolah_id', request()->route('sekolah_id'));
                    $query->where('semester_id', request()->route('semester_id'));
                    $query->where('jenis_rombel', 51);
                });
				$query->withWhereHas('single_nilai_ekstrakurikuler');
            },
		])->find($request->route('anggota_rombel_id'));
		$budaya_kerja = BudayaKerja::with(['catatan_budaya_kerja' => function($query){
			$query->where('anggota_rombel_id', request()->route('anggota_rombel_id'));
		}])->get();
		$find_anggota_rombel_pilihan = AnggotaRombel::where(function($query) use ($get_siswa){
			$query->whereHas('rombongan_belajar', function($query) use ($get_siswa){
				$query->where('jenis_rombel', 16);
				$query->where('sekolah_id', request()->route('sekolah_id'));
				$query->where('semester_id', request()->route('semester_id'));
			});
			$query->where('peserta_didik_id', $get_siswa->peserta_didik_id);
		})->with([
			'rombongan_belajar' => function($query) use ($get_siswa){
				$query->where('jenis_rombel', 16);
				$query->where('sekolah_id', request()->route('sekolah_id'));
				$query->where('semester_id', request()->route('semester_id'));
				$query->with([
					'pembelajaran' => function($query) use ($get_siswa){
						$callback = function($query) use ($get_siswa){
							$query->whereHas('anggota_rombel', function($query) use ($get_siswa){
								$query->where('peserta_didik_id', $get_siswa->peserta_didik_id);
								$query->whereHas('rombongan_belajar', function($query){
									$query->where('jenis_rombel', 16);
									$query->where('sekolah_id', request()->route('sekolah_id'));
									$query->where('semester_id', request()->route('semester_id'));
								});
							});
						};
						$query->with([
							'anggota_rombel' => function($query) use ($get_siswa){
								$query->where('peserta_didik_id', $get_siswa->peserta_didik_id);
							},
							'kelompok',
							'nilai_akhir' => $callback,
							'nilai_akhir_pengetahuan' => $callback,
							'nilai_akhir_keterampilan' => $callback,
							'nilai_akhir_pk' => $callback,
							'nilai_akhir_kurmer' => $callback,
							'deskripsi_mata_pelajaran' => $callback,
							'single_deskripsi_mata_pelajaran' => $callback,
						]);
						//$query->whereNull('induk_pembelajaran_id');
						$query->whereNotNull('kelompok_id');
						$query->whereNotNull('no_urut');
						$query->orderBy('kelompok_id', 'asc');
						$query->orderBy('no_urut', 'asc');
					},
				]);
			},
		])->get();
		$tanggal_rapor = get_setting('tanggal_rapor', request()->route('sekolah_id'), request()->route('semester_id'));
		if($get_siswa->rombongan_belajar->semester->semester == 2 && $get_siswa->rombongan_belajar->tingkat >= 12){
			$tanggal_rapor = get_setting('tanggal_rapor_kelas_akhir', request()->route('sekolah_id'), request()->route('semester_id'));
		}
		if($tanggal_rapor) {
            $tanggal_rapor = Carbon::parse($tanggal_rapor)->translatedFormat('d F Y');
        } else {
            $tanggal_rapor = Carbon::now()->translatedFormat('d F Y');
        }
		$rombel_4_tahun = RombelEmpatTahun::with(['rombongan_belajar'])->where('sekolah_id', request()->route('sekolah_id'))->where('semester_id', request()->route('semester_id'))->get();
		$jurusan_sp_id = [];
		$opsi = 'naik';
		$rombel = $get_siswa->rombongan_belajar;
		if($rombel->tingkat >= 12 || $rombel->tingkat == 12 && !$rombel->rombel_empat_tahun){
            $opsi = 'lulus';
        }
        foreach($rombel_4_tahun as $r4){
            $jurusan_sp_id[] = $r4->rombongan_belajar->jurusan_sp_id;
        }
        if($rombel->tingkat == 12 && in_array($rombel->jurusan_sp_id, $jurusan_sp_id)){
            $opsi = 'naik';
        }
		$params = array(
			'budaya_kerja' => $budaya_kerja,
			'get_siswa'	=> $get_siswa,
			'tanggal_rapor'	=> $tanggal_rapor,
			'cari_tingkat_akhir'	=> $cari_tingkat_akhir,
			'rombel_4_tahun' => $rombel_4_tahun,
			'find_anggota_rombel_pilihan' => $find_anggota_rombel_pilihan,
			'opsi' => $opsi,
		);
		//return view('cetak.rapor_nilai', $params);
		//return view('cetak.rapor_catatan', $params);
		$pdf = PDF::loadView('cetak.blank', $params, [], [
			'mode' => '+aCJK',
			'autoScriptToLang' => true,
			'autoLangToFont' => true,
			'format' => 'A4',
			'margin_left' => 15,
			'margin_right' => 15,
			'margin_top' => 15,
			'margin_bottom' => 15,
			'margin_header' => 5,
			'margin_footer' => 5,
		]);
		$pdf->getMpdf()->defaultfooterfontsize=7;
		$pdf->getMpdf()->defaultfooterline=0;
		$general_title = $get_siswa->peserta_didik->nama;
		$general_title .= ' - ';
		$general_title .= $get_siswa->rombongan_belajar->nama;
		$pdf->getMpdf()->SetFooter($general_title.'|{PAGENO}|Dicetak dari '.config('app.name').' v.'.get_setting('app_version'));
		$rapor_nilai = view('cetak.rapor_akademik', $params);
		$pdf->getMpdf()->WriteHTML($rapor_nilai);
		$pdf->getMpdf()->WriteHTML('<pagebreak />');
		$rapor_catatan = view('cetak.rapor_lampiran', $params);
		$pdf->getMpdf()->WriteHTML($rapor_catatan);
		$pdf->getMpdf()->allow_charset_conversion = true;
		return $pdf->stream('RAPOR '.$general_title.'.pdf');
	}
}
