<?php
set_time_limit(0);
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\Sekolah;
use App\Models\Pembelajaran;
use App\Models\Agama;
use App\Models\MstWilayah;
use App\Models\Ptk;
use App\Models\MataPelajaran;
use App\Models\JurusanSp;
use App\Models\Jurusan;
use App\Models\RombonganBelajar;
use App\Models\Kurikulum;
use App\Models\PesertaDidik;
use App\Models\AnggotaRombel;
use App\Models\PdKeluar;
use App\Models\Ekstrakurikuler;
use App\Models\BimbingPd;
use App\Models\AnggotaAktPd;
use App\Models\AktPd;
use App\Models\Mou;
use App\Models\Dudi;
use Carbon\Carbon;

function get_setting($key, $sekolah_id = NULL, $semester_id = NULL){
    $data = Setting::where(function($query) use ($key, $sekolah_id, $semester_id){
        $query->where('key', $key);
        if($sekolah_id){
            $query->where('sekolah_id', $sekolah_id);
        }
        if($semester_id){
            $query->where('semester_id', $semester_id);
        }
    })->first();
    return ($data) ? $data->value : NULL;
}
function semester_id(){
    return Semester::where('periode_aktif', 1)->first()?->semester_id;
}
function jam_sinkron(){
    $timezone = config('app.timezone');
    $start = Carbon::create(date('Y'), date('m'), date('d'), '00', '00', '01', 'Asia/Jakarta');
    $end = Carbon::create(date('Y'), date('m'), date('d'), '03', '00', '00', 'Asia/Jakarta');
    $now = Carbon::now()->timezone($timezone);
    $jam_sinkron = Carbon::now()->timezone($timezone)->isBetween($start, $end, false);
    return $jam_sinkron;
}
function http_client($satuan, $data_sync){
    $response = Http::withOptions([
        'verify' => false,
    ])->withHeaders([
        'x-api-key'  => $data_sync['sekolah_id'],
        'x-api-npsn' => $data_sync['npsn'] ?? NULL,
    ])->retry(3, 100)->post(config('erapor.api_url').$satuan, $data_sync);
    return $response->object();
}
function http_dashboard($satuan, $data_sync){
    $response = Http::withOptions([
        'verify' => false,
    ])->retry(3, 100)->post(config('erapor.dashboard_url').$satuan, $data_sync);
    return $response->object();
}
function getMatev($sekolah_id, $npsn, $semester_id){
    $matev_rapor = [];
    $response = Http::withToken(get_setting('token_dapodik', $sekolah_id))->get(get_setting('url_dapodik', $sekolah_id).'/WebService/getMatevNilai?npsn='.$npsn.'&semester_id='.$semester_id.'&a_dari_template=1');
    if($response->successful()){
        $result = $response->object();
        if($result){
            $matev_rapor = collect($result->rows);
        }
    }
    return $matev_rapor;
}
function getUpdaterID($sekolah_id, $npsn, $semester_id, $email){
    $updater_id = NULL;
    try {
        $getPengguna = Http::withToken(get_setting('token_dapodik', $sekolah_id))->get(get_setting('url_dapodik', $sekolah_id).'/WebService/getPengguna?npsn='.$npsn.'&semester_id='.$semester_id);
        if($getPengguna->successful()){
            $users = $getPengguna->object();
            if($users && isset($users->rows) && count($users->rows) > 0){
                $pengguna = collect($users->rows);
                $user_id = $pengguna->first(function ($value, $key) use ($email){
                    return strtolower($value->username) == strtolower($email);
                });
                
                if($user_id){
                    $updater_id = $user_id->pengguna_id;
                } else {
                    // Fallback to the first user (usually the school admin) if email is not found
                    $updater_id = $pengguna->first()->pengguna_id;
                }
            }
        }
    } catch (\Throwable $th) {
        //throw $th;
    }
    return $updater_id;
}
function table_sync(){
    return [
        'ref.paket_ukk',
        'ref.kompetensi_dasar',
        'ref.capaian_pembelajaran',
        'users',
        'unit_ukk',
        'tujuan_pembelajaran',
        'tp_pkl',
        'tp_nilai',
        'tp_mapel',
        'sekolah',
        'rombongan_belajar',
        'rombel_4_tahun',
        'rencana_ukk',
        'rencana_penilaian',
        'rencana_budaya_kerja',
        'rapor_pts',
        'ptk_keluar',
        'prestasi',
        'praktik_kerja_lapangan',
        'prakerin',
        'peserta_didik',
        'pembelajaran',
        'pd_pkl',
        'pd_keluar',
        'nilai_us',
        'nilai_un',
        'nilai_ukk',
        'nilai_tp',
        'nilai_sumatif',
        'nilai_sikap',
        'nilai_remedial',
        'nilai_rapor',
        'nilai_pts',
        'nilai_pkl',
        'nilai_karakter',
        'nilai_ekstrakurikuler',
        'nilai_budaya_kerja',
        'nilai_akhir',
        'nilai',
        'mou',
        'kewirausahaan',
        'kenaikan_kelas',
        'kd_nilai',
        'kasek',
        'jurusan_sp',
        'guru',
        'gelar_ptk',
        'ekstrakurikuler',
        'dudi',
        'deskripsi_sikap',
        'deskripsi_mata_pelajaran',
        'catatan_wali',
        'catatan_ppk',
        'catatan_budaya_kerja',
        'bobot_keterampilan',
        'bimbing_pd',
        'aspek_budaya_kerja',
        'asesor',
        'anggota_rombel',
        'anggota_kewirausahaan',
        'anggota_akt_pd',
        'akt_pd',
        'absensi_pkl',
        'absensi',
    ];
}
function get_table($table, $sekolah_id, $tahun_ajaran_id, $semester_id, $count = NULL){
    $request = DB::table($table)->where(function($query) use ($table, $sekolah_id, $tahun_ajaran_id, $semester_id){
        if(in_array($table, ['ref.kompetensi_dasar'])){
            $query->whereExists(function ($query) {
                $query->select(DB::raw(1))
                      ->from('users')
                      ->whereColumn('ref.kompetensi_dasar.user_id', 'users.user_id');
            });
        }
        if(in_array($table, ['ref.paket_ukk', 'users']) || Schema::hasColumn($table, 'sekolah_id')){
            $query->where('sekolah_id', $sekolah_id);
        }
        if(in_array($table, ['ref.capaian_pembelajaran'])){
            $query->where('is_dir', 0);
        }
        if (Schema::hasColumn($table, 'tahun_ajaran_id')) {
            $query->where('tahun_ajaran_id', $tahun_ajaran_id);
        }
        if (Schema::hasColumn($table, 'semester_id')) {
            $query->where('semester_id', $semester_id);
        }
        if (Schema::hasColumn($table, 'last_sync')) {
            $query->whereRaw('updated_at > last_sync');
        }
    });
    if($count){
        return $request->count();
    } else {
        return $request->get();
    }
}
function nama_table($table){
    $data = str_replace('_', ' ', $table);
    $data = str_replace('ref.', '', $data);
    return ucwords($data);
}
function prepare_send($str){
    return rawurlencode(base64_encode(gzcompress(encryptor(serialize($str)))));
}
function prepare_receive($str){
    return unserialize(decryptor(gzuncompress(base64_decode(rawurldecode($str)))));
}
function encryptor($str){
    return $str;
}
function decryptor($str){
    return $str;
}
function jenis_gtk($query){
    $data['tendik'] = array(11, 30, 40, 41, 42, 43, 44, 57, 58, 59, 91, 93);
    $data['guru'] = array(3, 4, 5, 6, 7, 8, 9, 10, 12, 13, 14, 20, 25, 26, 51, 52, 53, 54, 56, 92);
    $data['instruktur'] = array(97);
    $data['asesor'] = array(98);
    return collect($data[$query]);
}
function merdeka($nama_kurikulum){
    return Str::contains($nama_kurikulum, 'Merdeka');
}
function is_ppa($semester_id){
    return ($semester_id >= 20221);
}
function is_new_ppa($semester_id){
    return ($semester_id >= 20251);
}
function get_string_between($string, $start, $end){
    $string = ' ' . $string;
    $ini = strpos($string, $start);
    if ($ini == 0) return '';
    $ini += strlen($start);
    $len = strpos($string, $end, $ini) - $ini;
    return substr($string, $ini, $len);
}
function hasRole($roles, $team){
    return auth()->user()->hasRole($roles, $team);
}
function fase($tingkat){
    $fase = 'F';
    if($tingkat == 10){
        $fase = 'E';
    }
    if($tingkat == 1 || $tingkat == 2){
        $fase = 'A';
    }
    if($tingkat == 3 || $tingkat == 4){
        $fase = 'B';
    }
    if($tingkat == 5 || $tingkat == 6){
        $fase = 'C';
    }
    if($tingkat == 7 || $tingkat == 8 || $tingkat == 9){
        $fase = 'D';
    }
    return $fase;
}
function tingkat($fase){
    $tingkat = [12];
    if($fase == 'A'){
        $tingkat = [1, 2];
    }
    if($fase == 'B'){
        $tingkat = [3, 4];
    }
    if($fase == 'C'){
        $tingkat = [5, 6];
    }
    if($fase == 'D'){
        $tingkat = [7, 8, 9];
    }
    if($fase == 'E'){
        $tingkat = [10];
    }
    return $tingkat;
}
function clean($string){
    $string = str_replace(' ', '-', $string); // Replaces all spaces with hyphens.
    $string = preg_replace('/[^A-Za-z0-9\-]/', '', $string); // Removes special chars.
    return preg_replace('/-+/', '-', $string); // Replaces multiple hyphens with single one.
}
function clearing($string){
    $string = str_replace(' ', '', $string); // Replaces all spaces with hyphens.
    $string = preg_replace('/[^A-Za-z0-9\-]/', '', $string); // Removes special chars.
    return preg_replace('/-+/', '', $string); // Replaces multiple hyphens with single one.
}
function filter_agama_siswa($pembelajaran_id, $rombongan_belajar_id){
    $ref_agama = Agama::all();
	$agama_id = [];
	foreach ($ref_agama as $agama) {
        $nama_agama = str_replace('Budha', 'Buddha', $agama->nama);
        $agama_id[$agama->agama_id] = $nama_agama;
    }
    $get_mapel = Pembelajaran::with('mata_pelajaran')->find($pembelajaran_id);
    // Mapel tidak ditemukan → NULL (tanpa saring agama). Dulu mengembalikan SELURUH daftar agama → where agama_id =
    // "Islam" → SQL error 500 di halaman Nilai Akhir.
    if(!$get_mapel || !$get_mapel->mata_pelajaran){
        return NULL;
    }
    if($get_mapel){
        $nama_mapel = str_replace('Pendidikan Agama', '', $get_mapel->mata_pelajaran->nama);
        $nama_mapel = str_replace('KongHuChu', 'Konghuchu', $nama_mapel);
        $nama_mapel = str_replace('Kong Hu Chu', 'Konghuchu', $nama_mapel);
        $nama_mapel = str_replace('dan Budi Pekerti', '', $nama_mapel);
        $nama_mapel = str_replace('Pendidikan Kepercayaan terhadap', '', $nama_mapel);
        $nama_mapel = str_replace('Tuhan YME', 'Kepercayaan kpd Tuhan YME', $nama_mapel);
        $nama_mapel = trim($nama_mapel);
        $agama_id = array_search($nama_mapel, $agama_id);
    }
    return $agama_id ?: NULL;
}
function keterangan_ukk($n, $lang = 'ID')
{
    if ($lang == 'ID') {
        if (!$n) {
            $predikat 	= '';
        /*} elseif ($n >= 90) {
            $predikat 	= 'Sangat Kompeten';
        } elseif ($n >= 75 && $n <= 89) {
            $predikat 	= 'Kompeten';
        } elseif ($n >= 70 && $n <= 74) {
            $predikat 	= 'Cukup Kompeten';
        } elseif ($n < 70) {
            $predikat 	= 'Belum Kompeten';
        }*/
        /*
        0-69 = Belum Kompeten
        70-100 = Kompeten
        */
        } elseif($n >= 70){
            $predikat 	= 'Kompeten';
        } else {
            $predikat 	= 'Belum Kompeten';
        }
        if(semester_id() >= 20251){
            if($n < 61){
                $predikat 	= 'Belum Kompeten';
            } elseif($n < 75){
                $predikat 	= 'Cukup Kompeten';
            } elseif($n < 90){
                $predikat 	= 'Kompeten';
            } else {
                $predikat 	= 'Sangat Kompeten';
            }
        }
    } else {
        if (!$n) {
            $predikat 	= '';
        /*} elseif ($n >= 90) {
            $predikat 	= 'Highly Competent';
        } elseif ($n >= 75 && $n <= 89) {
            $predikat 	= 'Competent';
        } elseif ($n >= 70 && $n <= 74) {
            $predikat 	= 'Partly Competent';
        } elseif ($n < 70) {
            $predikat 	= 'Not Yet Competent';
        }*/
        } elseif($n >= 70){
            $predikat 	= 'Competent';
        } else {
            $predikat 	= 'Not Yet Competent';
        }
        if (semester_id() >= 20251) {
            if ($n < 61) {
                $predikat = 'Not Yet Competent';
            } elseif ($n < 75) { // Meng-cover semua dari 61 sampai sebelum 75
                $predikat = 'Fairly Competent'; 
            } elseif ($n < 90) { // Meng-cover semua dari 75 sampai sebelum 90
                $predikat = 'Competent';
            } else {
                $predikat = 'Highly Competent';
            }
        }
    }
    return $predikat;
}
function get_current_git_commit( $branch='main' ) {
  // Folder .git di server dimiliki root (deploy via git pull root) → tak terbaca oleh PHP-FPM. Dulu = error 500
  // di halaman Cek Pembaharuan; kini dianggap "tidak diketahui".
  $path = base_path(sprintf( '.git/refs/heads/%s', $branch ));
  if ( is_readable($path) && $hash = @file_get_contents($path) ) {
    return trim($hash);
  } else {
    return false;
  }
}
function getLastCommit(){
    $url = 'https://api.github.com/repos/eraporsmk/erapor8';
    try {
        $response = Http::withOptions([
            'verify' => false,
        ])->withToken(config('app.github_token'))->get($url);
        $result = $response->object();
        $pushed_at = Carbon::parse($result->pushed_at)->format('Y-m-d H:i:s');
    } catch (\Throwable $th) {
        $pushed_at = NULL;
    }
    return $pushed_at;
}
function getCurrentHead(){
    $url = 'https://api.github.com/repos/eraporsmk/erapor8/commits/'.get_current_git_commit();
    try {
        $response = Http::withOptions([
            'verify' => false,
        ])->withToken(config('app.github_token'))->get($url);
        $result = $response->object();
        $pushed_at = Carbon::parse($result->commit->author->date)->format('Y-m-d H:i:s');
    } catch (\Throwable $th) {
        $pushed_at = NULL;
    }
    return $pushed_at;
}
function cekDiff($last, $head){
    $diff = [
        'invert' => NULL,
        'human' => NULL,
    ];
    if($last && $head){
        $diff = Carbon::parse($head)->diff(Carbon::parse($last));
        $diff = [
            'invert' => $diff->invert,
            'human' => Carbon::parse($head)->diffForHumans(Carbon::parse($last)),
            'second' => Carbon::parse($head)->diffInSeconds(Carbon::parse($last)),
        ];
    }
    return $diff;
}
function cekUpdate(){
    $tersedia = FALSE;
    try {
        $response = Http::post('sync.erapor-smk.net/api/v8/version');
        if($response->successful()){
            $version = $response->object();
            if (version_compare($version->version, get_setting('app_version')) > 0) {
                $tersedia = TRUE;
            }
        }
    } catch (\Throwable $th) {
        //throw $th;
    }
    return $tersedia;
}
function mapel_agama(){
	return ['100014000', '100014140', '100015000', '100015010', '100016000', '100016010', '109011000', '109011010', '100011000', '100011070', '100013000', '100013010', '100012000', '100012050'];
}
function filter_pembelajaran_agama($agama_siswa, $nama_agama){
    $nama_agama = str_replace('Budha', 'Buddha', $nama_agama);
	$nama_agama = str_replace('Pendidikan Agama', '', $nama_agama);
	$nama_agama = str_replace('dan Budi Pekerti', '', $nama_agama);
	$nama_agama = str_replace('Pendidikan Kepercayaan', '', $nama_agama);
	$nama_agama = str_replace('terhadap', 'kpd', $nama_agama);
	$nama_agama = str_replace('KongHuChu', 'Konghuchu', $nama_agama);
	$nama_agama = str_replace('Kong Hu Chu', 'Konghuchu', $nama_agama);
	$nama_agama = trim($nama_agama);
	$agama_siswa = str_replace('KongHuChu', 'Konghuchu', $agama_siswa);
	$agama_siswa = str_replace('Kong Hu Chu', 'Konghuchu', $agama_siswa);
    $agama_siswa = str_replace('Kepercayaan ', '', $agama_siswa);
    if ($agama_siswa == $nama_agama) {
        return true;
    } else {
        return false;
    }
}
function status_kenaikan($status){
    if ($status == 1) {
        $status_teks = 'Naik ke kelas';
    } elseif ($status == 2) {
        $status_teks = 'Tetap dikelas';
    } elseif ($status == 3) {
        $status_teks = 'Lulus';
    } else {
        $status_teks = 'Tidak Lulus';
    }
    return $status_teks;
}
function safe_substr($val, $maxLen){
    if ($val === null) return null;
    $str = trim((string)$val);
    if ($str === '') return $str;
    return function_exists('mb_substr') ? mb_substr($str, 0, $maxLen, 'UTF-8') : substr($str, 0, $maxLen);
}
function ensure_erapor_schema_widened(){
    static $widened = null;
    if ($widened !== null) return $widened;
    $widened = false;
    try {
        $col = DB::selectOne("SELECT character_maximum_length FROM information_schema.columns WHERE table_schema = 'ref' AND table_name = 'mst_wilayah' AND column_name = 'kode_bps'");
        if ($col && isset($col->character_maximum_length) && (int)$col->character_maximum_length >= 10) {
            $widened = true;
        } else {
            DB::statement("ALTER TABLE ref.mst_wilayah ALTER COLUMN kode_bps TYPE character varying(10)");
            $widened = true;
        }
    } catch (\Throwable $e) {
        \Log::warning('Auto-widen ref.mst_wilayah.kode_bps skipped: ' . $e->getMessage());
        $widened = false;
    }
    return $widened;
}
function update_wilayah($wilayah){
    static $knownKodeWilayah = [];
    $bpsMaxLen = ensure_erapor_schema_widened() ? 10 : 7;
    $kodeWilayah = safe_substr($wilayah->kode_wilayah, 8);
    $mstKode = safe_substr($wilayah->mst_kode_wilayah ?? null, 8);

    // Root wilayah (000000) atau nilai kosong/self-reference harus null agar lolos FK ref_mst_wilayah_mst_kode_wilayah_foreign
    if ($kodeWilayah === '000000' || $mstKode === '' || $mstKode === $kodeWilayah) {
        $mstKode = null;
    }

    if ($mstKode !== null && !isset($knownKodeWilayah[$mstKode])) {
        $parentExists = DB::table('ref.mst_wilayah')->where('kode_wilayah', $mstKode)->exists();
        if (!$parentExists) {
            if ($mstKode === '000000') {
                MstWilayah::updateOrCreate(
                    ['kode_wilayah' => '000000'],
                    [
                        'nama' => 'Indonesia',
                        'id_level_wilayah' => 0,
                        'mst_kode_wilayah' => null,
                        'negara_id' => 'ID',
                        'asal_wilayah' => null,
                        'kode_bps' => null,
                        'kode_dagri' => null,
                        'kode_keu' => null,
                        'deleted_at' => null,
                        'last_sync' => now(),
                    ]
                );
                $knownKodeWilayah['000000'] = true;
            } else {
                // Parent tidak ada di ref.mst_wilayah dan tidak tersedia di rantai parrent_recursive
                $mstKode = null;
            }
        } else {
            $knownKodeWilayah[$mstKode] = true;
        }
    }

    $data = MstWilayah::updateOrCreate(
        [
            'kode_wilayah' => $kodeWilayah,
        ],
        [
            'nama' => $wilayah->nama,
            'id_level_wilayah' => $wilayah->id_level_wilayah,
            'mst_kode_wilayah' => $mstKode,
            'negara_id' => safe_substr($wilayah->negara_id, 2),
            'asal_wilayah' => safe_substr($wilayah->asal_wilayah, 8),
            'kode_bps' => safe_substr($wilayah->kode_bps, $bpsMaxLen),
            'kode_dagri' => safe_substr($wilayah->kode_dagri, 10),
            'kode_keu' => safe_substr($wilayah->kode_keu, 10),
            'deleted_at' => $wilayah->expired_date ?? null,
            'last_sync' => $wilayah->last_sync ?? now(),
        ]
    );
    $knownKodeWilayah[$kodeWilayah] = true;
    return $data;
}
function proses_wilayah($wilayah, $recursive){
    if(!$recursive){
        return update_wilayah($wilayah);
    }
    $chain = [];
    $curr = $wilayah;
    $depth = 0;
    while ($curr && $depth < 10) {
        $chain[] = $curr;
        $curr = $curr->parrent_recursive ?? null;
        $depth++;
    }
    // Proses dari leluhur paling atas (negara/provinsi) ke bawah (desa) agar FK parent selalu tersedia
    $chain = array_reverse($chain);
    $kecamatan = NULL;
    $kabupaten = NULL;
    $provinsi = NULL;
    foreach ($chain as $node) {
        $saved = update_wilayah($node);
        $level = (int)($node->id_level_wilayah ?? 0);
        if ($level === 1) {
            $provinsi = $saved;
        } elseif ($level === 2) {
            $kabupaten = $saved;
        } elseif ($level === 3) {
            $kecamatan = $saved;
        }
    }
    return [
        'kecamatan' => $kecamatan,
        'kabupaten' => $kabupaten,
        'provinsi' => $provinsi,
    ];
}
function array_to_object($array) {
   $obj = new stdClass();

   foreach ($array as $k => $v) {
      if (strlen($k)) {
         if (is_array($v)) {
            $obj->{$k} = array_to_object($v); //RECURSION
         } else {
            $obj->{$k} = $v;
         }
      }
   }
   
   return $obj;
}
function simpan_ptk($data){
    if($data){
        $data = array_to_object($data);
        try {
            if(isset($data->wilayah)){
                proses_wilayah($data->wilayah, TRUE);
            }
        } catch (\Throwable $e) {
            \Log::warning('proses_wilayah gagal pada simpan_ptk (' . ($data->nama ?? '-') . '): ' . $e->getMessage());
        }
        $random = Str::random(6);
        $data->email = ($data->email) ? $data->email : strtolower($random).'@erapor-smk.net';
        $data->email = strtolower($data->email);
        $data->nuptk = ($data->nuptk) ? $data->nuptk : mt_rand();
        $jenis_ptk_id = 0;
        $create_guru = Ptk::withTrashed()->updateOrCreate(
            [
                'guru_id' => $data->ptk_id
            ],
            [
                'guru_id_dapodik'       => $data->ptk_id,
                'sekolah_id' 			=> request()->sekolah_id,
                'nama' 					=> $data->nama,
                'nuptk' 				=> $data->nuptk,
                'nip' 					=> $data->nip,
                'nik' 					=> safe_substr($data->nik, 16),
                'jenis_kelamin' 		=> $data->jenis_kelamin,
                'tempat_lahir' 			=> $data->tempat_lahir,
                'tanggal_lahir' 		=> $data->tanggal_lahir,
                'status_kepegawaian_id'	=> $data->status_kepegawaian_id,
                'jenis_ptk_id' 			=> $data->ptk_terdaftar->jenis_ptk_id,
                'jabatan_ptk_id' 		=> $data->tugas_tambahan?->jabatan_ptk_id,
                'agama_id' 				=> $data->agama_id,
                'alamat' 				=> $data->alamat_jalan,
                'rt' 					=> $data->rt,
                'rw' 					=> $data->rw,
                'desa_kelurahan' 		=> $data->desa_kelurahan,
                'kecamatan' 			=> $data->wilayah->nama ?? '-',
                'kode_wilayah'			=> safe_substr($data->kode_wilayah, 8),
                'kode_pos'				=> ($data->kode_pos) ? safe_substr($data->kode_pos, 5) : 0,
                'no_hp'					=> ($data->no_hp) ? safe_substr($data->no_hp, 20) : 0,
                'email' 				=> $data->email,
                'is_dapodik'			=> 1,
                'last_sync'				=> Carbon::now()->subDays(30),
                'deleted_at' => NULL,
            ]
        );
        if(isset($data->rwy_pend_formal)){
            $gelar_ptk_id = [];
            foreach($data->rwy_pend_formal as $rwy_pend_formal){
                $gelar_ptk_id[] = $rwy_pend_formal->riwayat_pendidikan_formal_id;
                $riwayat_pendidikan_formal_id = strtolower($rwy_pend_formal->riwayat_pendidikan_formal_id);
                $ptk_id = $rwy_pend_formal->ptk_id;
            }
        }
        return $create_guru;
    }
}
function insert_jurusan($data){
    $jurusan_induk = NULL;
    if($data->jurusan_induk){
        $jurusan_induk = Jurusan::find($data->jurusan_induk);
    }
    Jurusan::updateOrCreate(
        [
            'jurusan_id' => $data->jurusan_id
        ],
        [
            'nama_jurusan' => $data->nama_jurusan,
            'untuk_sma' => $data->untuk_sma,
            'untuk_smk' => $data->untuk_smk,
            'untuk_pt' => $data->untuk_pt,
            'untuk_slb' => $data->untuk_slb,
            'untuk_smklb' => $data->untuk_smklb,
            'jenjang_pendidikan_id' => $data->jenjang_pendidikan_id,
            'jurusan_induk' => ($jurusan_induk) ? $data->jurusan_induk : NULL,
            'level_bidang_id' => $data->level_bidang_id,
            'last_sync' => Carbon::now()->subDays(30),
            'deleted_at' => NULL,
        ]
    );
}
function insert_kurikulum($data){
    $jurusan = NULL;
    if($data->jurusan_id){
        $jurusan = Jurusan::find($data->jurusan_id);
    }
    Kurikulum::updateOrCreate(
        [
            'kurikulum_id' => $data->kurikulum_id
        ],
        [
            'nama_kurikulum'			=> $data->nama_kurikulum,
            'mulai_berlaku'				=> $data->mulai_berlaku,
            'sistem_sks'				=> $data->sistem_sks,
            'total_sks'					=> $data->total_sks,
            'jenjang_pendidikan_id'		=> $data->jenjang_pendidikan_id,
            'jurusan_id'				=> ($jurusan) ? $data->jurusan_id : NULL,
            'last_sync'					=> Carbon::now()->subDays(30),
            'deleted_at' => NULL,
        ]
    );
}
function insert_jurusan_sp($data){
    $find = Jurusan::find($data->jurusan_id);
    if($find){
        JurusanSp::withTrashed()->updateOrCreate(
            [
                'jurusan_sp_id' => $data->jurusan_sp_id,
            ],
            [
                'jurusan_sp_id_dapodik' => $data->jurusan_sp_id,
                'sekolah_id' => request()->sekolah_id,
                'jurusan_id' => $data->jurusan_id,
                'nama_jurusan_sp' => $data->nama_jurusan_sp,
                'last_sync' => Carbon::now()->subDays(30),
                'deleted_at' => NULL,
            ]
        );
    }
}
function insert_rombel($data){
    $jurusan = NULL;
    $jurusan_sp = NULL;
    if(isset($data->jurusan_sp)){
        insert_jurusan_sp($data->jurusan_sp);
        $jurusan = Jurusan::find($data->jurusan_sp->jurusan_id);
        $jurusan_sp = JurusanSp::find($data->jurusan_sp_id);
    }
    if(isset($data->Soft_delete)){
        $soft_delete = ($data->Soft_delete) ? now() : NULL;
    } else {
        $soft_delete = ($data->soft_delete) ? now() : NULL;
    }
    $rombel = RombonganBelajar::withTrashed()->updateOrCreate(
        [
            'rombongan_belajar_id' => $data->rombongan_belajar_id,
        ],
        [
            'sekolah_id' => request()->sekolah_id,
            'semester_id' => $data->semester_id,
            'jurusan_id' => ($jurusan) ? $data->jurusan_sp->jurusan_id : NULL,
            'jurusan_sp_id' => ($jurusan_sp) ? $data->jurusan_sp_id : NULL,
            'kurikulum_id' => $data->kurikulum_id,
            'nama' => $data->nama,
            'guru_id' => $data->ptk_id,
            'ptk_id' => $data->ptk_id,
            'tingkat' => $data->tingkat_pendidikan_id,
            'jenis_rombel' => $data->jenis_rombel,
            'rombel_id_dapodik' => $data->rombongan_belajar_id,
            'last_sync' => Carbon::now()->subDays(30),
            'deleted_at' => NULL,
        ]
    );
    hapus_rombel_ganda($rombel);
}
/**
 * Rombel GANDA dari sinkron Dapodik: bila rombel dihapus lalu dibuat ulang di Dapodik, ID-nya baru, sehingga
 * sinkron menambah baris baru dan baris lama (ID yang sudah tidak ada di Dapodik) tetap tampil — mis.
 * "XII AK BAHASA ASING" dua kali di Matpel Pilihan. Setiap rombel reguler (1) / matpel pilihan (16) yang
 * diterima dari Dapodik menyingkirkan (soft delete, bisa dipulihkan) rombel lain bernama sama pada sekolah,
 * semester, jenis & tingkat yang sama — HANYA yang tidak ikut diperbarui sinkron 10 menit terakhir, supaya
 * dua rombel yang sama-sama masih dikirim Dapodik tidak saling menghapus.
 *
 * @return int jumlah rombel ganda yang disingkirkan
 */
function hapus_rombel_ganda($rombel){
    if(!$rombel || !in_array((int) $rombel->jenis_rombel, [1, 16], true)){
        return 0;
    }
    $ganda = RombonganBelajar::where('sekolah_id', $rombel->sekolah_id)
        ->where('semester_id', $rombel->semester_id)
        ->where('jenis_rombel', $rombel->jenis_rombel)
        ->where('tingkat', $rombel->tingkat)
        ->whereRaw('lower(trim(nama)) = ?', [mb_strtolower(trim($rombel->nama))])
        ->where('rombongan_belajar_id', '<>', $rombel->rombongan_belajar_id)
        ->where(function($query){
            $query->whereNull('updated_at')->orWhere('updated_at', '<', Carbon::now()->subMinutes(10));
        })
        ->get();
    foreach($ganda as $lama){
        $lama->delete();
        Log::info('Sinkron Dapodik: rombel ganda disingkirkan', [
            'nama' => $lama->nama,
            'semester_id' => $lama->semester_id,
            'rombel_lama' => $lama->rombongan_belajar_id,
            'rombel_baru' => $rombel->rombongan_belajar_id,
        ]);
    }
    return $ganda->count();
}
function simpan_rombel($data){
    $data = array_to_object($data);
    if($data->jurusan_sp){
        insert_jurusan($data->jurusan_sp->jurusan);
    }
    insert_kurikulum($data->kurikulum);
    insert_rombel($data);
}
function simpan_rombongan_belajar($data){
    $data = array_to_object($data);
    if($data->jurusan_sp){
        insert_jurusan($data->jurusan_sp->jurusan);
    }
    insert_kurikulum($data->kurikulum);
    insert_rombel($data);
}
function simpan_mapel($data){
    MataPelajaran::updateOrCreate(
        [
            'mata_pelajaran_id' => $data->mata_pelajaran_id,
        ],
        [
            'jurusan_id' 				=> $data->jurusan_id,
            'nama'						=> $data->nama,
            'pilihan_sekolah'			=> $data->pilihan_sekolah,
            'pilihan_kepengawasan'		=> $data->pilihan_kepengawasan,
            'pilihan_buku'				=> $data->pilihan_buku,
            'pilihan_evaluasi'			=> $data->pilihan_evaluasi,
            'last_sync'					=> Carbon::now()->subDays(30),
            'deleted_at' => NULL,
        ]
    );
}
function insert_mata_pelajaran($data){
    if($data && $data->jurusan_id){
        $jurusan = Jurusan::find($data->jurusan_id);
        if($jurusan){
            simpan_mapel($data);
        }
    } else {
        simpan_mapel($data);
    }
}
function simpan_pembelajaran($data){
    $data = array_to_object($data);
    $find = RombonganBelajar::find($data->rombongan_belajar_id);
    if (!$find) {
        $trashed = RombonganBelajar::withTrashed()->find($data->rombongan_belajar_id);
        $mapelLabel = $data->nama_mata_pelajaran ?? ($data->mata_pelajaran_id ?? '-');
        if ($trashed) {
            throw new \RuntimeException("Rombongan belajar ({$data->rombongan_belajar_id}) berstatus terhapus di e-Rapor untuk mapel {$mapelLabel}.");
        }
        throw new \RuntimeException("Rombongan belajar ({$data->rombongan_belajar_id}) belum ada di e-Rapor untuk mapel {$mapelLabel} (sinkronkan Rombongan Belajar terlebih dahulu).");
    }
    $ptkId = null;
    if (!empty($data->ptk_terdaftar)) {
        simpan_ptk($data->ptk_terdaftar);
        $ptkId = $data->ptk_terdaftar->ptk_id ?? null;
    }
    insert_mata_pelajaran($data->mata_pelajaran);
    Pembelajaran::withTrashed()->updateOrCreate(
        [
            'pembelajaran_id' => $data->pembelajaran_id
        ],
        [
            'pembelajaran_id_dapodik' => $data->pembelajaran_id,
            'induk_pembelajaran_id' => $data->induk_pembelajaran_id,
            'semester_id' => $data->semester_id,
            'sekolah_id'				=> request()->sekolah_id,
            'rombongan_belajar_id'		=> $data->rombongan_belajar_id,
            'guru_id'					=> $ptkId,
            'mata_pelajaran_id'			=> $data->mata_pelajaran_id,
            'nama_mata_pelajaran'		=> $data->nama_mata_pelajaran,
            'kkm'						=> 0,
            'is_dapodik'				=> 1,
            'last_sync'					=> Carbon::now()->subDays(30),
            'deleted_at' => NULL,
        ]
    );
    if (!empty($data->sub_mapel) && is_iterable($data->sub_mapel)) {
        foreach($data->sub_mapel as $sup){
            simpan_pembelajaran($sup);
        }
    }
}
function simpan_anggota_rombel($data, $deleted_at){
    AnggotaRombel::withTrashed()->updateOrCreate(
        [
            'anggota_rombel_id' => $data->anggota_rombel_id,
        ],
        [
            'sekolah_id' => request()->sekolah_id,
            'semester_id' => request()->semester_id,
            'rombongan_belajar_id' => $data->rombongan_belajar_id,
            'peserta_didik_id' => $data->peserta_didik_id,
            'anggota_rombel_id_dapodik' => $data->anggota_rombel_id,
            'last_sync' => Carbon::now()->subDays(30),
            'deleted_at' => $deleted_at,
        ]
    );
}
function simpan_pd_keluar($data){
    $data = array_to_object($data);
    simpan_pd($data, now());
    AnggotaRombel::where('sekolah_id', request()->sekolah_id)
        ->where('semester_id', request()->semester_id)
        ->where('peserta_didik_id', $data->peserta_didik_id)
        ->delete();
    PdKeluar::updateOrCreate(
        [
            'peserta_didik_id' => $data->peserta_didik_id,
        ],
        [
            'sekolah_id' => request()->sekolah_id,
            'semester_id' => request()->semester_id,
            'last_sync' => Carbon::now()->subDays(30),
        ]
    );
}
function simpan_reconcile_pd_aktif($data){
    $data = array_to_object($data);
    $rawIds = isset($data->active_ids) ? (array) $data->active_ids : [];
    $activeIds = array_values(array_filter($rawIds, fn($id) => is_string($id) && $id !== ''));
    if (empty($activeIds)) {
        return 0;
    }
    $sekolahId = request()->sekolah_id;
    $semesterId = $data->semester_id ?? request()->semester_id;
    if (!$sekolahId || !$semesterId) {
        return 0;
    }
    return AnggotaRombel::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semesterId)
        ->whereHas('rombongan_belajar', function($q) use ($sekolahId, $semesterId){
            $q->where('sekolah_id', $sekolahId)
                ->where('semester_id', $semesterId)
                ->where('jenis_rombel', 1);
        })
        ->whereNotIn('peserta_didik_id', $activeIds)
        ->delete();
}
function simpan_pd_aktif($data){
    $data = array_to_object($data);
    simpan_pd($data, NULL);
    PdKeluar::where('peserta_didik_id', $data->peserta_didik_id)
        ->where('semester_id', request()->semester_id)
        ->delete();
}
function simpan_peserta_didik_aktif($data){
    $data = array_to_object($data);
    simpan_pd($data, NULL);
    PdKeluar::where('peserta_didik_id', $data->peserta_didik_id)
        ->where('semester_id', request()->semester_id)
        ->delete();
}
function simpan_pd($data, $deleted_at){
    static $pekerjaan_ids = null;
    if ($pekerjaan_ids === null) {
        $pekerjaan_ids = \Illuminate\Support\Facades\DB::table('ref.pekerjaan')->pluck('pekerjaan_id')->toArray();
    }
    
    $wilayah = NULL;
    if(isset($data->wilayah)){
        try {
            $wilayah = proses_wilayah($data->wilayah, TRUE);
        } catch (\Throwable $e) {
            \Log::warning('proses_wilayah gagal pada simpan_pd (' . ($data->nama ?? '-') . '): ' . $e->getMessage());
        }
    }
    $kecamatan = NULL;
    if($wilayah){
        try {
            $kecamatan = ($wilayah['kecamatan']) ? $wilayah['kecamatan']->nama : 0;
        } catch (\Throwable $e) {
            //$e
        }
    }
    PesertaDidik::withTrashed()->updateOrCreate(
        [
            'peserta_didik_id' => $data->peserta_didik_id
        ],
        [
            'peserta_didik_id_dapodik' => $data->peserta_didik_id,
            'sekolah_id'		=> request()->sekolah_id,
            'nama' 				=> $data->nama,
            'no_induk' 			=> (isset($data->registrasi_peserta_didik) && $data->registrasi_peserta_didik->nipd) ? $data->registrasi_peserta_didik->nipd : 0,
            'nisn' 				=> $data->nisn,
            'nik'               => safe_substr($data->nik, 16),
            'jenis_kelamin' 	=> ($data->jenis_kelamin) ?? 0,
            'tempat_lahir' 		=> ($data->tempat_lahir) ?? 0,
            'tanggal_lahir' 	=> $data->tanggal_lahir,
            'agama_id' 			=> ($data->agama_id) ?? 0,
            'status' 			=> 'Anak Kandung',
            'anak_ke' 			=> ($data->anak_keberapa) ?? 0,
            'alamat' 			=> ($data->alamat_jalan) ?? 0,
            'rt' 				=> ($data->rt) ?? 0,
            'rw' 				=> ($data->rw) ?? 0,
            'desa_kelurahan' 	=> ($data->desa_kelurahan) ?? 0,
            'kecamatan' 		=> $kecamatan,
            'kode_pos' 			=> ($data->kode_pos) ? safe_substr($data->kode_pos, 5) : 0,
            'no_telp' 			=> ($data->nomor_telepon_rumah) ? safe_substr($data->nomor_telepon_rumah, 20) : 0,
            'no_hp' 			=> ($data->nomor_telepon_seluler) ? safe_substr($data->nomor_telepon_seluler, 20) : 0,
            'sekolah_asal' 		=> (isset($data->registrasi_peserta_didik)) ? $data->registrasi_peserta_didik->sekolah_asal : 0,
            'diterima' 			=> (isset($data->registrasi_peserta_didik)) ? $data->registrasi_peserta_didik->tanggal_masuk_sekolah : NULL,
            'diterima_kelas'    => ($data->diterima_dikelas ?? false) ? (($data->diterima_dikelas->rombongan_belajar ?? false) ? $data->diterima_dikelas->rombongan_belajar->nama : NULL) : NULL,
            'kode_wilayah' 		=> safe_substr($data->kode_wilayah, 8),
            'email' 			=> $data->email,
            'nama_ayah' 		=> ($data->nama_ayah) ?? 0,
            'nama_ibu' 			=> ($data->nama_ibu_kandung) ?? 0,
            'kerja_ayah' 		=> (isset($data->pekerjaan_id_ayah) && in_array($data->pekerjaan_id_ayah, $pekerjaan_ids)) ? $data->pekerjaan_id_ayah : 1,
            'kerja_ibu' 		=> (isset($data->pekerjaan_id_ibu) && in_array($data->pekerjaan_id_ibu, $pekerjaan_ids)) ? $data->pekerjaan_id_ibu : 1,
            'nama_wali' 		=> ($data->nama_wali) ?? 0,
            'alamat_wali' 		=> ($data->alamat_jalan) ?? 0,
            'telp_wali' 		=> ($data->nomor_telepon_seluler) ? safe_substr($data->nomor_telepon_seluler, 20) : 0,
            'kerja_wali' 		=> (isset($data->pekerjaan_id_wali) && in_array($data->pekerjaan_id_wali, $pekerjaan_ids)) ? $data->pekerjaan_id_wali : 1,
            'active' 			=> 1,
            'last_sync' => Carbon::now()->subDays(30),
            'deleted_at' => $deleted_at,
        ]
    );
    if(isset($data->anggota_rombel)){
        $find = RombonganBelajar::find($data->anggota_rombel->rombongan_belajar_id);
        if($find){
            simpan_anggota_rombel($data->anggota_rombel, $deleted_at);
        }
    }
}
function simpan_ekskul($data){
    $data = array_to_object($data);
    insert_rombel($data->rombongan_belajar);
    $find = Ptk::find($data->rombongan_belajar->ptk_id);
    if($find){
        Ekstrakurikuler::withTrashed()->updateOrCreate(
            [
                'ekstrakurikuler_id' => $data->id_kelas_ekskul,
            ],
            [
                'id_kelas_ekskul' => $data->id_kelas_ekskul,
                'semester_id' => request()->semester_id,
                'sekolah_id'	=> request()->sekolah_id,
                'guru_id' => $data->rombongan_belajar->ptk_id,
                'nama_ekskul' => $data->nm_ekskul,
                'is_dapodik' => 1,
                'rombongan_belajar_id'	=> $data->rombongan_belajar_id,
                'alamat_ekskul' => $data->rombongan_belajar->ruang?->nm_ruang ?? NULL,
                'last_sync'	=> Carbon::now()->subDays(30),
                'deleted_at' => NULL,
            ]
        );
    } else {
        abort(500, 'Sinkronisasi Ekskul Gagal: Pembina (PTK) tidak ditemukan di database eRapor. ID PTK Dapodik: ' . ($data->rombongan_belajar->ptk_id ?? 'NULL') . ' | Nama Ekskul: ' . ($data->nm_ekskul ?? 'NULL') . ' | ID Ekskul: ' . ($data->id_kelas_ekskul ?? 'NULL') . '. Pastikan data Guru/PTK tersebut sudah disinkronkan ke eRapor terlebih dahulu.');
    }
}
function simpan_anggota_ekskul($data){
    $data = array_to_object($data);
    simpan_pd($data->pd, NULL);
    simpan_anggota_rombel($data, NULL);
}
function simpan_dudi($data){
    $data = array_to_object($data);
    $dudi = Dudi::withTrashed()->updateOrCreate(
        [
            'dudi_id' => $data->dudi_id
        ],
        [
            'dudi_id_dapodik' => $data->dudi_id,
            'sekolah_id'		=> request()->sekolah_id,
            'nama'				=> $data->nama,
            'bidang_usaha_id'	=> safe_substr($data->bidang_usaha_id, 10),
            'nama_bidang_usaha'	=> '-',
            'alamat_jalan'		=> $data->alamat_jalan,
            'rt'				=> $data->rt,
            'rw'				=> $data->rw,
            'nama_dusun'		=> $data->nama_dusun,
            'desa_kelurahan'	=> $data->desa_kelurahan,
            'kode_wilayah'		=> safe_substr($data->kode_wilayah, 8),
            'kode_pos'			=> safe_substr($data->kode_pos, 5),
            'lintang'			=> $data->lintang,
            'bujur'				=> $data->bujur,
            'nomor_telepon'		=> safe_substr($data->nomor_telepon, 20),
            'nomor_fax'			=> safe_substr($data->nomor_fax, 20),
            'email'				=> $data->email,
            'website'			=> $data->website,
            'npwp'				=> safe_substr($data->npwp, 15),
            'last_sync' => Carbon::now()->subDays(30),
            'deleted_at' => NULL,
        ]
    );
    foreach($data->mou as $mou){
        $dudi->nama_bidang_usaha = safe_substr($mou->nama_bidang_usaha, 40) ?? '-';
        $dudi->save();
        Mou::withTrashed()->updateOrCreate(
            [
                'mou_id' => $mou->mou_id
            ],
            [
                'mou_id_dapodik' => $mou->mou_id,
                'id_jns_ks'			=> $mou->id_jns_ks,
                'dudi_id'			=> $mou->dudi_id,
                'dudi_id_dapodik'	=> $mou->dudi_id,
                'sekolah_id'		=> request()->sekolah_id,
                'nomor_mou'			=> $mou->nomor_mou,
                'judul_mou'			=> $mou->judul_mou,
                'tanggal_mulai'		=> $mou->tanggal_mulai,
                'tanggal_selesai'	=> ($mou->tanggal_selesai) ? $mou->tanggal_selesai : date('Y-m-d'),
                'nama_dudi'			=> $mou->nama_dudi,
                'npwp_dudi'			=> safe_substr($mou->npwp_dudi, 15),
                'nama_bidang_usaha'	=> safe_substr($mou->nama_bidang_usaha, 40) ?? '-',
                'telp_kantor'		=> safe_substr($mou->telp_kantor, 20),
                'fax'				=> safe_substr($mou->fax, 20),
                'contact_person'	=> $mou->contact_person,
                'telp_cp'			=> safe_substr($mou->telp_cp, 20),
                'jabatan_cp'		=> safe_substr($mou->jabatan_cp, 40),
                'last_sync' => Carbon::now()->subDays(30),
                'deleted_at' => NULL,
            ]
        );
        foreach($mou->akt_pd as $akt_pd){
            AktPd::withTrashed()->updateOrCreate(
                [
                    'akt_pd_id' => $akt_pd->id_akt_pd
                ],
                [
                    'akt_pd_id_dapodik' => $akt_pd->id_akt_pd,
                    'sekolah_id'	=> request()->sekolah_id,
                    'mou_id'		=> $mou->mou_id,
                    'id_jns_akt_pd'	=> $akt_pd->id_jns_akt_pd,
                    'judul_akt_pd'	=> $akt_pd->judul_akt_pd,
                    'sk_tugas'		=> ($akt_pd->sk_tugas) ? $akt_pd->sk_tugas : '-',
                    'tgl_sk_tugas'	=> $akt_pd->tgl_sk_tugas,
                    'ket_akt'		=> $akt_pd->ket_akt,
                    'a_komunal'		=> $akt_pd->a_komunal,
                    'last_sync'		=> Carbon::now()->subDays(30),
                    'deleted_at' => NULL,
                ]
            );
            if($akt_pd->anggota_akt_pd){
                foreach($akt_pd->anggota_akt_pd as $anggota_akt_pd){
                    if($anggota_akt_pd->registrasi_peserta_didik){
                        $find = PesertaDidik::find($anggota_akt_pd->registrasi_peserta_didik->peserta_didik_id);
                        if($find){
                            $create_anggota_akt_pd = AnggotaAktPd::withTrashed()->updateOrCreate(
                                [
                                    'anggota_akt_pd_id' => $anggota_akt_pd->id_ang_akt_pd,
                                ],
                                [
                                    'id_ang_akt_pd' => $anggota_akt_pd->id_ang_akt_pd,
                                    'sekolah_id'		=> request()->sekolah_id,
                                    'akt_pd_id'			=> $akt_pd->id_akt_pd,
                                    'peserta_didik_id'	=> $anggota_akt_pd->registrasi_peserta_didik->peserta_didik_id,
                                    'nm_pd'				=> $anggota_akt_pd->nm_pd,
                                    'nipd'				=> $anggota_akt_pd->nipd,
                                    'jns_peran_pd'		=> $anggota_akt_pd->jns_peran_pd,
                                    'last_sync' => Carbon::now()->subDays(30),
                                    'deleted_at' => NULL,
                                ]
                            );
                        }
                    }
                }
            }
            if($akt_pd->bimbing_pd){
                foreach($akt_pd->bimbing_pd as $bimbing_pd){
                    $find = Ptk::withTrashed()->find($bimbing_pd->ptk_id);
                    if($find){
                        $create_bimbing_pd = BimbingPd::withTrashed()->updateOrCreate(
                            [
                                'bimbing_pd_id' => $bimbing_pd->id_bimb_pd
                            ],
                            [
                                'id_bimb_pd' => $bimbing_pd->id_bimb_pd,
                                'sekolah_id'		=> request()->sekolah_id,
                                'akt_pd_id'			=> $akt_pd->id_akt_pd,
                                'guru_id'			=> $bimbing_pd->ptk_id,
                                'ptk_id'			=> $bimbing_pd->ptk_id,
                                'urutan_pembimbing'	=> $bimbing_pd->urutan_pembimbing,
                                'last_sync' => Carbon::now()->subDays(30),
                                'deleted_at' => NULL,
                            ]
                        );
                    }
                }
            }
        }
    }
}
function simpan_anggota_matpil($data){
    $data = array_to_object($data);
    $pd = PesertaDidik::find($data->peserta_didik_id);
    $rombel = RombonganBelajar::find($data->rombongan_belajar_id);
    if($pd && $rombel){
        simpan_anggota_rombel($data, NULL);
    }
}
function simpan_cek_sekolah($data){
    $data = array_to_object($data);
    $sekolah = Sekolah::find($data->sekolah_id);
    return $sekolah;
}

function hitung_data_erapor($table, $sekolah_id, $semester_id = null){
    $sekolah = \App\Models\Sekolah::find($sekolah_id);
    if(!$sekolah) return 0;

    switch($table){
        case 'ptk':
            $ptkQuery = $sekolah->ptk()->where('is_dapodik', 1);
            if (\Illuminate\Support\Facades\Schema::hasTable('ptk_keluar')) {
                $ptkQuery->whereDoesntHave('ptk_keluar');
            }
            return $ptkQuery->count();
        case 'rombel':
        case 'rombongan_belajar':
            return \App\Models\RombonganBelajar::where('sekolah_id', $sekolah_id)
                ->where('semester_id', $semester_id)
                ->whereIn('jenis_rombel', [1, 8, 9, 16])->count();
        case 'pd_aktif':
        case 'peserta_didik_aktif':
            return \App\Models\PesertaDidik::whereHas('anggota_rombel', fn($q) => 
                $q->where('semester_id', $semester_id)->whereHas('rombongan_belajar', fn($r) => 
                    $r->where('sekolah_id', $sekolah_id)->where('jenis_rombel', 1)
                )
            )->whereDoesntHave('pd_keluar', fn($q) => $q->where('semester_id', $semester_id))->count();
        case 'pd_keluar':
        case 'peserta_didik_keluar':
            return \App\Models\PesertaDidik::whereHas('pd_keluar', fn($q) => $q->where('semester_id', $semester_id))->count();
        case 'anggota_matpil':
            return \App\Models\AnggotaRombel::where('semester_id', $semester_id)->whereHas('rombongan_belajar', fn($r) => 
                $r->where('sekolah_id', $sekolah_id)->where('jenis_rombel', 16)
            )->count();
        case 'pembelajaran':
            return \App\Models\Pembelajaran::where('semester_id', $semester_id)->whereHas('rombongan_belajar', fn($r) => 
                $r->where('sekolah_id', $sekolah_id)
            )->count();
        case 'ekskul':
        case 'ekstrakurikuler':
            return \App\Models\Ekstrakurikuler::where('semester_id', $semester_id)->where('sekolah_id', $sekolah_id)->count();
        case 'anggota_ekskul':
            return \App\Models\AnggotaRombel::where('semester_id', $semester_id)->whereHas('rombongan_belajar', fn($r) => 
                $r->where('sekolah_id', $sekolah_id)->where('jenis_rombel', 51)
            )->count();
        case 'dudi':
            return \App\Models\Dudi::where('sekolah_id', $sekolah_id)->count();
        default:
            return 0;
    }
}
