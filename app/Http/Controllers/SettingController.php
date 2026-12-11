<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use App\Services\PasswordBawaan;
use App\Services\DumpPostgres;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Services\BackupArchiveService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\Role;
use App\Models\Permission;
use App\Models\User;
use App\Models\Team;
use App\Models\Setting;
use App\Models\Semester;
use App\Models\Sekolah;
use App\Models\RombelEmpatTahun;
use App\Models\Ptk;
use App\Models\RombonganBelajar;
use App\Models\Kasek;
use App\Models\PesertaDidik;
use App\Models\Pembelajaran;
use App\Models\Ekstrakurikuler;
use App\Models\StatusPenilaian;
use Artisan;
use Storage;
use Config;
use File;

class SettingController extends Controller
{
    public function __construct(){
        $this->folder = strtolower(str_replace(' ', '-', config('app.name')));
    }
    public function index(){
        if(request()->data == 'backup'){
            if(!Storage::disk('local')->exists($this->folder)){
                Storage::disk('local')->makeDirectory($this->folder, 0777, true, true);
            }
            $files = File::allFiles(storage_path('app/private/'.$this->folder));
            $array = [];
            foreach($files as $file){
                $array[] = [
                    'fileName' => $this->folder.'/'.$file->getFilename(),
                    'fileSize' => $this->bytesToMB($file->getSize()),
                    'fileDate' => date('Y-m-d H:i:s', $file->getMTime()),
                ];
            }
            $data = [
                'files' => $array,
                'path' => base_path(),
                'folder' => $this->folder,
                'db' => [
                    'driver' => config('database.default'),
                    'host' => config('database.connections.'.config('database.default').'.host'),
                    'username' => config('database.connections.'.config('database.default').'.username'),
                ]
            ];
        } else {
            $sekolah = Sekolah::with(['kepala_sekolah' => function($query){
                $query->where('semester_id', request()->semester_id);
            }])->find(request()->sekolah_id);
            $get_rombel_4_tahun = RombelEmpatTahun::with(['rombongan_belajar'])->where('sekolah_id', request()->sekolah_id)->where('semester_id', request()->semester_id)->get();
            $rombel_4_tahun = RombelEmpatTahun::where('sekolah_id', request()->sekolah_id)->where('semester_id', request()->semester_id)->get();
            $plucked = $rombel_4_tahun->pluck('rombongan_belajar_id');
            $tendik = jenis_gtk('tendik')->all();
            $guru = jenis_gtk('guru')->all();
            $jenis_ptk = array_merge($tendik, $guru);
            $data = [
                'semester_id' => semester_id(),
                'semester' => Semester::whereHas('tahun_ajaran', function($query){
                    $query->where('periode_aktif', 1);
                })->orderBy('semester_id', 'DESC')->take(4)->get(),
                'tanggal_rapor' => get_setting('tanggal_rapor', request()->sekolah_id, request()->semester_id),
                'tanggal_rapor_kelas_akhir' => get_setting('tanggal_rapor_kelas_akhir', request()->sekolah_id, request()->semester_id),
                'kepala_sekolah' => ($sekolah->kepala_sekolah) ? $sekolah->kepala_sekolah->guru_id : $sekolah->guru_id,
                'jabatan' => get_setting('jabatan', request()->sekolah_id, request()->semester_id),
                'zona' => get_setting('zona', request()->sekolah_id),
                'data_guru' => Ptk::where(function($query) use ($jenis_ptk){
                    $query->where('sekolah_id', request()->sekolah_id);
                    $query->whereIn('jenis_ptk_id', $jenis_ptk);
                    $query->whereDoesntHave('ptk_keluar', function($query){
                        $query->where('semester_id', request()->semester_id);
                    });
                })->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang')->orderBy('nama')->get(),
                'data_rombel' => RombonganBelajar::where(function($query){
                    $query->where('jenis_rombel', 1);
                    $query->where('sekolah_id', request()->sekolah_id);
                    $query->where('semester_id', request()->semester_id);
                    $query->whereIn('tingkat', [11, 12, 13]);
                })->select('rombongan_belajar_id', 'nama')->get(),
                'rombel_4_tahun' => $plucked->all(),
                'url_dapodik' => get_setting('url_dapodik', request()->sekolah_id),
                'token_dapodik' => get_setting('token_dapodik', request()->sekolah_id),
                'logo_sekolah' => get_setting('logo_sekolah', request()->sekolah_id),
                'logo_dinas' => get_setting('logo_dinas', request()->sekolah_id),
                'kop_gambar' => get_setting('kop_gambar', request()->sekolah_id),
                'bg_login' => get_setting('bg_login'),
                'ttd_kepsek' => get_setting('ttd_kepsek', request()->sekolah_id, request()->semester_id),
                'ttd_tinggi' => get_setting('ttd_tinggi', request()->sekolah_id, request()->semester_id),
                'ttd_lebar' => get_setting('ttd_lebar', request()->sekolah_id, request()->semester_id),
                'ttd_top' => get_setting('ttd_top', request()->sekolah_id, request()->semester_id),
                'ttd_left' => get_setting('ttd_left', request()->sekolah_id, request()->semester_id),
                'periode' => substr(request()->semester_id, -1),
                'sekolah' => $sekolah,
                'google_oauth_enabled' => filter_var(get_setting('google_oauth_enabled') ?? env('GOOGLE_OAUTH_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
                'google_client_id' => get_setting('google_client_id') ?: config('services.google.client_id'),
                'google_client_secret_set' => !empty(get_setting('google_client_secret') ?: config('services.google.client_secret')),
                'google_belajar_only' => get_setting('google_belajar_only') === null ? true : filter_var(get_setting('google_belajar_only'), FILTER_VALIDATE_BOOLEAN),
                'google_redirect_uri' => url('/auth/google/callback'),
            ];
        }
        return response()->json($data);
    }
    private function bytesToMB($bytes) {
        return number_format($bytes / (1024 * 1024), 2);
    }
    public function update(Request $request){
        $request->validate(
            [
                'jabatan' => 'required',
                'semester_id' => 'required',
                'zona' => 'required',
                'photo' => 'nullable|image|mimes:jpg,jpeg,png|max:1024',
                'bg_login' => 'nullable|image|mimes:jpg,jpeg,png|max:1024',
                'logo_dinas' => 'nullable|image|mimes:jpg,jpeg,png|max:1024',
                'kop_gambar' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
                'ttd_kepsek' => 'nullable|image|mimes:jpg,jpeg,png|max:1024',
                'ttd_tinggi' => 'nullable|numeric',
                'ttd_lebar' => 'nullable|numeric',
                'ttd_top' => 'nullable|numeric',
                'ttd_left' => 'nullable|numeric',
            ],
            [
                'semester_id.required' => 'Periode Aktif tidak boleh kosong.',
                'zona.required' => 'Zona Waktu tidak boleh kosong.',
                'jabatan.required' => 'Jabatan Kepala sekolah tidak boleh kosong.',
                'photo.image' => 'Logo sekolah harus berupa berkas gambar',
                'photo.mimes' => 'Logo sekolah harus berekstensi (jpg, jpeg, png)',
                'photo.max' => 'Logo sekolah maksimal 1 MB.',
                'bg_login.image' => 'Kustom Background harus berupa berkas gambar',
                'bg_login.mimes' => 'Kustom Background harus berekstensi (jpg, jpeg, png)',
                'bg_login.max' => 'Kustom Background maksimal 1 MB.',
                'logo_dinas.image' => 'Logo Dinas harus berupa berkas gambar',
                'logo_dinas.mimes' => 'Logo Dinas harus berekstensi (jpg, jpeg, png)',
                'logo_dinas.max' => 'Logo Dinas maksimal 1 MB.',
                'kop_gambar.image' => 'Gambar Kop harus berupa berkas gambar',
                'kop_gambar.mimes' => 'Gambar Kop harus berekstensi (jpg, jpeg, png)',
                'kop_gambar.max' => 'Gambar Kop maksimal 2 MB.',
                'ttd_kepsek.image' => 'File TTD Kepala Sekolah harus berupa berkas gambar',
                'ttd_kepsek.mimes' => 'File TTD Kepala harus berekstensi (jpg, jpeg, png)',
                'ttd_kepsek.max' => 'File TTD Kepala maksimal 1 MB.',
                'ttd_tinggi.numeric' => 'Ukuran Tinggi harus berupa angka.',
                'ttd_lebar.numeric' => 'Ukuran Lebar harus berupa angka.',
                'ttd_top.numeric' => 'Minus Margin Atas harus berupa angka.',
                'ttd_left.numeric' => 'Minus Margin Kiri harus berupa angka.',
            ]
        );
        Semester::where('periode_aktif', 1)->update(['periode_aktif' => 0]);
        $s = Semester::find($request->semester_id);
        $s->periode_aktif = 1;
        $s->save();
        if($request->tanggal_rapor){
            Setting::updateOrCreate(
                [
                    'key' => 'tanggal_rapor',
                    'sekolah_id' => $request->sekolah_id,
                    'semester_id' => $request->semester_aktif,
                ],
                [
                    'value' => $request->tanggal_rapor,
                ]
            );
        }
        if($request->tanggal_rapor_pts){
            Setting::updateOrCreate(
                [
                    'key' => 'tanggal_rapor_pts',
                    'sekolah_id' => $request->sekolah_id,
                    'semester_id' => $request->semester_aktif,
                ],
                [
                    'value' => $request->tanggal_rapor_pts,
                ]
            );
        }
        if($request->tanggal_rapor_kelas_akhir){
            Setting::updateOrCreate(
                [
                    'key' => 'tanggal_rapor_kelas_akhir',
                    'sekolah_id' => $request->sekolah_id,
                    'semester_id' => $request->semester_aktif,
                ],
                [
                    'value' => $request->tanggal_rapor_kelas_akhir,
                ]
            );
        }
        if($request->tanggal_rapor_uts){
            Setting::updateOrCreate(
                [
                    'key' => 'tanggal_rapor_uts',
                    'sekolah_id' => $request->sekolah_id,
                    'semester_id' => $request->semester_aktif,
                ],
                [
                    'value' => $request->tanggal_rapor_uts,
                ]
            );
        }
        Setting::updateOrCreate(
            [
                'key' => 'zona',
                'sekolah_id' => $request->sekolah_id,
            ],
            [
                'value' => $request->zona,
            ]
        );
        Config::set('global.'.$request->sekolah_id.'.zona', $request->zona);
        if($request->rombel_4_tahun){
            $rombongan_belajar_id = [];
            foreach(json_decode($request->rombel_4_tahun) as $rombel_4_tahun){
                $rombongan_belajar_id[] = $rombel_4_tahun;
                RombelEmpatTahun::updateOrCreate(
                    [
                        'rombongan_belajar_id' => $rombel_4_tahun,
                        'sekolah_id' => $request->sekolah_id,
                        'semester_id' => $request->semester_aktif,
                    ],
                    [
                        'last_sync' => now(),
                    ]
                );
            }
            RombelEmpatTahun::whereNotIn('rombongan_belajar_id', $rombongan_belajar_id)->where('sekolah_id', $request->sekolah_id)->where('semester_id', $request->semester_aktif)->delete();
        } else {
            RombelEmpatTahun::where('sekolah_id', $request->sekolah_id)->where('semester_id', $request->semester_aktif)->delete();
        }
        Setting::where('key', 'token_dapodik')->where('sekolah_id',  request()->sekolah_id)->delete();
        Setting::where('key', 'url_dapodik')->where('sekolah_id',  request()->sekolah_id)->delete();
        if($request->token_dapodik){
            Setting::updateOrCreate(
                [
                    'key' => 'token_dapodik',
                    'sekolah_id' => request()->sekolah_id,
                    //'semester_id' => request()->semester_id,
                ],
                [
                    'value' => request()->token_dapodik,
                ]
            );
        }
        if($request->url_dapodik){
            Setting::updateOrCreate(
                [
                    'key' => 'url_dapodik',
                    'sekolah_id' => request()->sekolah_id,
                    //'semester_id' => request()->semester_id,
                ],
                [
                    'value' => request()->url_dapodik,
                ]
            );
        }
        $logo_sekolah = NULL;
        if($request->bg_login){
            $bg_login = $request->bg_login->store('images', 'public');
            Setting::updateOrCreate(
                [
                    'key' => 'bg_login',
                ],
                [
                    'value' => '/storage/images/'.basename($bg_login),
                ]
            );
        }
        // Kop Transkrip Nilai (per sekolah, tanpa semester): Logo Dinas (kiri kop otomatis) & Gambar Kop jadi.
        foreach(['logo_dinas', 'kop_gambar'] as $kunci){
            if($request->hasFile($kunci)){
                $berkas = $request->file($kunci)->store('images', 'public');
                Setting::updateOrCreate(
                    [
                        'key' => $kunci,
                        'sekolah_id' => request()->sekolah_id,
                    ],
                    [
                        'value' => '/storage/images/'.basename($berkas),
                    ]
                );
            }
        }
        if($request->ttd_kepsek){
            $ttd_kepsek = $request->ttd_kepsek->store('images', 'public');
            Setting::updateOrCreate(
                [
                    'key' => 'ttd_kepsek',
                    'sekolah_id' => request()->sekolah_id,
                    'semester_id' => request()->semester_aktif,
                ],
                [
                    'value' => '/storage/images/'.basename($ttd_kepsek),
                ]
            );
        }
        if($request->ttd_tinggi){
            Setting::updateOrCreate(
                [
                    'key' => 'ttd_tinggi',
                    'sekolah_id' => $request->sekolah_id,
                    'semester_id' => request()->semester_aktif,
                ],
                [
                    'value' => $request->ttd_tinggi,
                ]
            );
        } else {
            Setting::where(function($query){
                $query->where('key', 'ttd_tinggi');
                $query->where('semester_id', request()->semester_aktif);
                $query->where('sekolah_id',  request()->sekolah_id);
            })->delete();
        }
        if($request->ttd_lebar){
            Setting::updateOrCreate(
                [
                    'key' => 'ttd_lebar',
                    'sekolah_id' => $request->sekolah_id,
                    'semester_id' => request()->semester_aktif,
                ],
                [
                    'value' => $request->ttd_lebar,
                ]
            );
        } else {
            Setting::where(function($query){
                $query->where('key', 'ttd_lebar');
                $query->where('semester_id', request()->semester_aktif);
                $query->where('sekolah_id',  request()->sekolah_id);
            })->delete();
        }
        if($request->ttd_top){
            Setting::updateOrCreate(
                [
                    'key' => 'ttd_top',
                    'sekolah_id' => $request->sekolah_id,
                    'semester_id' => request()->semester_aktif,
                ],
                [
                    'value' => $request->ttd_top,
                ]
            );
        } else {
            Setting::where(function($query){
                $query->where('key', 'ttd_top');
                $query->where('semester_id', request()->semester_aktif);
                $query->where('sekolah_id',  request()->sekolah_id);
            })->delete();
        }
        if($request->ttd_left){
            Setting::updateOrCreate(
                [
                    'key' => 'ttd_left',
                    'sekolah_id' => $request->sekolah_id,
                    'semester_id' => request()->semester_aktif,
                ],
                [
                    'value' => $request->ttd_left,
                ]
            );
        } else {
            Setting::where(function($query){
                $query->where('key', 'ttd_left');
                $query->where('semester_id', request()->semester_aktif);
                $query->where('sekolah_id',  request()->sekolah_id);
            })->delete();
        }
        if($request->photo){
            $sekolah = Sekolah::find($request->sekolah_id);
            $logo = $request->photo->store('images', 'public');
            $sekolah->logo_sekolah = basename($logo);
            $sekolah->save();
            Setting::updateOrCreate(
                [
                    'key' => 'logo_sekolah',
                    'sekolah_id' => request()->sekolah_id,
                ],
                [
                    'value' => '/storage/images/'.basename($logo),
                ]
            );
            $logo_sekolah = '/storage/images/'.basename($logo);
        }
        //$sekolah->guru_id = $request->kepala_sekolah;
        Kasek::updateOrCreate(
            [
                'sekolah_id' => $request->sekolah_id,
                'semester_id' => $request->semester_aktif,
            ],
            [
                'guru_id' => $request->kepala_sekolah,
            ]
        );
        Setting::updateOrCreate(
            [
                'key' => 'jabatan',
                'sekolah_id' => request()->sekolah_id,
                'semester_id' => request()->semester_aktif,
            ],
            [
                'value' => request()->jabatan,
            ]
        );
        if ($request->has('google_oauth_enabled')) {
            Setting::updateOrCreate(
                ['key' => 'google_oauth_enabled'],
                ['value' => filter_var($request->google_oauth_enabled, FILTER_VALIDATE_BOOLEAN) ? '1' : '0']
            );
        }
        if ($request->has('google_belajar_only')) {
            Setting::updateOrCreate(
                ['key' => 'google_belajar_only'],
                ['value' => filter_var($request->google_belajar_only, FILTER_VALIDATE_BOOLEAN) ? '1' : '0']
            );
        }
        if ($request->filled('google_client_id')) {
            Setting::updateOrCreate(
                ['key' => 'google_client_id'],
                ['value' => trim($request->google_client_id)]
            );
        }
        if ($request->filled('google_client_secret')) {
            Setting::updateOrCreate(
                ['key' => 'google_client_secret'],
                ['value' => \Illuminate\Support\Facades\Crypt::encryptString(trim($request->google_client_secret))]
            );
        }
        $data = [
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Pengaturan berhasil disimpan',
            'logo_sekolah' => $logo_sekolah,
        ];
        return response()->json($data);
    }
    public function reset_setting(){
        // sekolah_id dikirim oleh setelan per sekolah (logo dinas, gambar kop) agar sekolah lain tidak ikut terhapus.
        Setting::where('key', request()->data)
            ->when(request()->sekolah_id, fn ($query) => $query->where('sekolah_id', request()->sekolah_id))
            ->delete();
    }
    /**
     * Daftar pengguna /pengaturan/pengguna.
     * Dulu filter sekolah+peran (subquery peran ber-team) diulang 5× di pencarian dengan OR tak dikelompokkan
     * (filter Jenis Pengguna pun hanya berlaku pada cabang email), dan cocok-tidaknya password bawaan dihitung
     * dengan bcrypt DI BROWSER per baris tiap render → halaman macet saat mengetik. Kini filter dipasang sekali,
     * pencarian dikelompokkan, dan status password bawaan dihitung di server (di-cache per hash) tanpa
     * mengirim hash password ke browser.
     */
    public function users(){
        $periode = request()->periode_aktif;
        $team = Team::where('name', $periode)->first();
        $cari = trim((string) request()->q);
        $peran = request()->role_id;
        $urut = in_array(request()->sortby, ['name', 'email', 'nuptk', 'nisn'], true) ? request()->sortby : 'name';
        $arah = strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc';
        $data = User::with(['roles' => function($query) use ($team){
            $query->wherePivot('team_id', $team?->id);
        }])->where('sekolah_id', request()->sekolah_id)
        ->whereHasRole(['guru', 'siswa', 'tu'], $periode)
        ->when($peran && $peran !== 'all', fn ($query) => $query->whereHasRole($peran, $periode))
        ->when($cari !== '', function($query) use ($cari){
            $pola = '%' . $cari . '%';
            $query->where(fn ($q) => $q->where('name', 'ILIKE', $pola)->orWhere('nuptk', 'ILIKE', $pola)
                ->orWhere('nisn', 'ILIKE', $pola)->orWhere('email', 'ILIKE', $pola));
        })->orderBy($urut, $arah)->paginate(request()->per_page);
        $data->getCollection()->each(function ($user) {
            $user->password_bawaan = $this->passwordBawaan($user->password, $user->default_password);
            $user->makeHidden('password');
        });
        $roles = Role::whereNotIn('id', [1,2,6])->get();
        return response()->json(['status' => 'success', 'data' => $data, 'roles' => $roles]);
    }
    /** Lihat App\Services\PasswordBawaan (dipakai juga /referensi/peserta-didik). */
    private function passwordBawaan(?string $hash, ?string $bawaan): bool {
        return PasswordBawaan::cek($hash, $bawaan);
    }
    /**
     * Admin masuk sebagai guru (dari /pengaturan/pengguna) tanpa tahu password guru.
     * Hanya admin periode aktif, hanya akun guru (guru_id terisi) di sekolah yang sama.
     * Mengembalikan payload sama persis dengan login biasa (token Sanctum baru milik guru);
     * frontend menyimpan sesi admin di localStorage "adminAsal" agar bisa "Kembali ke Admin".
     */
    public function login_sebagai(){
        $semester = Semester::find(request()->semester_id);
        $admin = request()->user();
        if(!$semester || !$admin->hasRole('admin', $semester->nama)){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Hanya Administrator yang boleh masuk sebagai pengguna lain.',
            ], 403);
        }
        $target = User::where('user_id', request()->user_id)
            ->where('sekolah_id', $admin->sekolah_id)
            ->whereNotNull('guru_id')
            ->first();
        if(!$target){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Pengguna bukan guru di sekolah ini.',
            ], 422);
        }
        Log::info('Admin masuk sebagai guru', [
            'admin' => $admin->email,
            'guru' => $target->email,
            'ip' => request()->ip(),
        ]);
        return response()->json(app(AuthController::class)->loggedUser($target));
    }
    /**
     * Satu password default untuk SEMUA akun PTK (guru/TU periode aktif, guru_id terisi) di sekolah admin.
     * password, password_dapo & default_password diisi sama → kolom Password di /pengaturan/pengguna menampilkannya.
     * Akun admin yang sedang memakai halaman ini tidak ikut diubah. Hash dibuat sekali lalu satu UPDATE.
     */
    public function password_ptk(){
        $semester = Semester::find(request()->semester_id);
        $admin = request()->user();
        if(!$semester || !$admin->hasRole('admin', $semester->nama)){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Hanya Administrator yang boleh mengubah password PTK.',
            ], 403);
        }
        $validasi = validator(request()->all(), [
            'password' => ['required', 'string', 'min:6', 'max:50', 'regex:/^\S+$/'],
        ], [
            'password.required' => 'Password default wajib diisi.',
            'password.min' => 'Password default minimal 6 karakter.',
            'password.max' => 'Password default maksimal 50 karakter.',
            'password.regex' => 'Password default tidak boleh mengandung spasi.',
        ]);
        if($validasi->fails()){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => $validasi->errors()->first(),
            ], 422);
        }
        $password = request()->password;
        $jumlah = User::where('sekolah_id', $admin->sekolah_id)
            ->whereNotNull('guru_id')
            ->where('user_id', '<>', $admin->user_id)
            ->whereHasRole(['guru', 'tu'], $semester->nama)
            ->update([
                'password' => bcrypt($password),
                'password_dapo' => md5($password),
                'default_password' => $password,
            ]);
        Log::info('Password default PTK diterapkan', [
            'admin' => $admin->email,
            'jumlah' => $jumlah,
            'ip' => request()->ip(),
        ]);
        return response()->json([
            'color' => $jumlah ? 'success' : 'warning',
            'title' => $jumlah ? 'Berhasil!' : 'Tidak ada perubahan',
            'text' => $jumlah
                ? "Password default diterapkan ke {$jumlah} akun PTK."
                : 'Tidak ada akun PTK di periode ini.',
        ]);
    }
    public function detil_user(){
        $team = Team::where('name', request()->periode_aktif)->first();
        $user = User::with(['roles'])->find(request()->user_id);
        $user_roles = $user->rolesTeams;
        $roles = [];
        if($user->guru_id){
            $roles = Role::select('id as value', 'display_name as text')->whereIn('name', ['waka', 'kaprog', 'internal'])->orderBy('id')->get();
        }
        $user->password_bawaan = $this->passwordBawaan($user->password, $user->default_password);
        $user->makeHidden('password');
        $collection = collect($user_roles);
        $sorted = $collection->sortBy('name', SORT_NATURAL);
        $data = [
            'user' => $user,
            'roles' => $roles,
            'permission' => $sorted->values()->all(),
        ];
        return response()->json($data);
    }
    public function update_user(){
        $user = User::find(request()->user_id);
        $update = NULL;
        $text_success = 'Unknow';
        $text_failed = 'Unknow';
        if(request()->aksi == 'hapus-akses'){
            $text_success = 'Hak Akses berhasil dihapus';
            $text_failed = 'Hak Akses Pengguna gagal dihapus.';
            $update = $user->removeRole(request()->role, request()->periode_aktif);
        }
        if(request()->aksi == 'reset-password'){
            $this->ensureDefaultPasswordColumnIfAvailable();
            $text_success = 'Password pengguna berhasil direset';
            $text_failed = 'Password pengguna gagal direset.';
            if(!$user->default_password){
                $user->default_password = strtolower(Str::random(8));
            }
            $user->password = bcrypt($user->default_password);
            $user->is_default_password = true;
            $update = $user->save();
        }
        if(request()->aksi == 'update-email-belajar'){
            request()->validate([
                'email_belajar' => [
                    'nullable',
                    'email',
                ],
            ], [
                'email_belajar.email' => 'Format email belajar.id tidak valid.',
            ]);
            $text_success = 'Email belajar.id pengguna berhasil diperbarui';
            $text_failed = 'Email belajar.id pengguna gagal diperbarui.';
            $emailBelajar = request()->email_belajar ? strtolower(trim(request()->email_belajar)) : null;
            if ($user->email_belajar !== $emailBelajar) {
                $user->google_id = null;
            }
            $user->email_belajar = $emailBelajar;
            $update = $user->save();
        }
        if($update){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => $text_success,
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => $text_failed.' Silahkan coba beberapa saat lagi!',
            ];
        }
        return response()->json($data);
    }
    public function update_akses(){
        $user = User::find(request()->user_id);
        foreach(request()->akses as $akses){
            if(!$user->hasRole($akses, request()->periode_aktif)){
                $user->addRole($akses, request()->periode_aktif);
            }
        }
        $data = [
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Data Pengguna berhasil diperbaharui',
        ];
        return response()->json($data);
    }
    public function generate_pengguna(){
        $function = 'generate_'.request()->aksi;
        $data = $this->{$function}();
        return response()->json($data);
    }
    private function generate_ptk(){
        $this->ensureDefaultPasswordColumnIfAvailable();
        $insert = 0;
        $data = Ptk::where(function($query){
            $query->whereDoesntHave('ptk_keluar', function($query){
                $query->where('semester_id', request()->semester_id);
            });
            $query->where('sekolah_id', request()->sekolah_id);
            $query->whereNotNull('email');
        })->with(['bimbing_pd' => function($query){
            $query->whereHas('akt_pd', function($query){
                $query->whereHas('anggota_akt_pd', function($query){
                    $query->whereHas('siswa', function($query){
                        $query->whereHas('anggota_rombel', function($query){
                            $query->where('semester_id', request()->semester_id);
                        });
                    });
                });
            });
        }])->get();
        $jenis_tu = jenis_gtk('tendik');
		$asesor = jenis_gtk('asesor');
        $PembinaRole = Role::where('name', 'pembina_ekskul')->first();
        $p5Role = Role::where('name', 'guru-p5')->first();
        $WalasRole = Role::where('name', 'wali')->first();
        $PilihanRole = Role::where('name', 'pilihan')->first();
        $adminRole = Role::where('name', 'admin')->first();
        $pembimbingRole = Role::where('name', 'pembimbing')->first();
        $all_role = ['pembina_ekskul', 'guru-p5', 'wali', 'admin', 'pembimbing'];
        if($data){
            foreach($data as $d){
                $insert++;
                $new_password = strtolower(Str::random(8));
                $user = User::where('guru_id', $d->guru_id)->first();
                $user_email = $this->check_email($d, 'guru_id');
                if($user){
                    $user->name = $d->nama_lengkap;
                    $user->save();
                } else {
                    $user = User::create([
                        'name' => $d->nama_lengkap,
						'email' => $user_email,
						'nuptk'	=> $d->nuptk,
						'password' => bcrypt($new_password),
						'last_sync'	=> now(),
						'sekolah_id'	=> request()->sekolah_id,
						'password_dapo'	=> md5($new_password),
						'guru_id'	=> $d->guru_id,
						'default_password' => $new_password,
						'is_default_password' => true,
                    ]);
                }
                $user->removeRoles($all_role, request()->periode_aktif);
                if($jenis_tu->contains($d->jenis_ptk_id)){
                    $role = Role::where('name', 'tu')->first();
                } elseif($asesor->contains($d->jenis_ptk_id)){
                    $role = Role::where('name', 'user')->first();
                } else {
                    $role = Role::where('name', 'guru')->first();
                }
                if($role && !$user->hasRole($role, request()->periode_aktif)){
                    $user->addRole($role, request()->periode_aktif);
                }
                $find_rombel = RombonganBelajar::where('guru_id', $d->guru_id)->where('semester_id', request()->semester_id)->where('jenis_rombel', 1)->first();
				if($find_rombel){
                    if(!$user->hasRole($WalasRole, request()->periode_aktif)){
                        $user->addRole($WalasRole, request()->periode_aktif);
                    }
                } else {
                    $user->removeRole($WalasRole, request()->periode_aktif);
                }
                $find_pilihan = RombonganBelajar::where('guru_id', $d->guru_id)->where('semester_id', request()->semester_id)->where('jenis_rombel', 16)->first();
				if($find_pilihan){
                    if(!$user->hasRole($PilihanRole, request()->periode_aktif)){
                        $user->addRole($PilihanRole, request()->periode_aktif);
                    }
                } else {
                    $user->removeRole($PilihanRole, request()->periode_aktif);
                }
                $find_mapel_p5 = Pembelajaran::where('guru_id', $d->guru_id)->where('semester_id', request()->semester_id)->where('mata_pelajaran_id', 200040000)->has('tema')->first();
                if($find_mapel_p5){
                    if(!$user->hasRole($p5Role, request()->periode_aktif)){
                        if(request()->semester_id <= 20251){
                            $user->addRole($p5Role, request()->periode_aktif);
                        }
                    } elseif(request()->semester_id >= 20251){
                        $user->removeRole($p5Role, request()->periode_aktif);
                    }
                } else {
                    $user->removeRole($p5Role, request()->periode_aktif);
                }
                if($this->hasMapelPkl($d->guru_id, request()->semester_id)){
                    if(!$user->hasRole($pembimbingRole, request()->periode_aktif)){
                        $user->addRole($pembimbingRole, request()->periode_aktif);
                    }
                } else {
                    $user->removeRole($pembimbingRole, request()->periode_aktif);
                }
                $find_ekskul = Ekstrakurikuler::where('guru_id', $d->guru_id)->where('semester_id', request()->semester_id)->first();
                if($find_ekskul){
                    if(!$user->hasRole($PembinaRole, request()->periode_aktif)){
                        $user->addRole($PembinaRole, request()->periode_aktif);
                    }
                } else {
                    $user->removeRole($PembinaRole, request()->periode_aktif);
                }
            }
        }
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'Pengguna PTK berhasil diperbaharui',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Pengguna PTK gagal diperbaharui. Silahkan coba beberapa saat lagi!',
            ];
        }
        return $data;
    }
    private function hasMapelPkl($guruId, $semesterId): bool
    {
        return Pembelajaran::where('semester_id', $semesterId)
            ->where('mata_pelajaran_id', 800001000)
            ->where(function($query) use ($guruId){
                $query->where('guru_id', $guruId)
                    ->orWhere('guru_pengajar_id', $guruId);
            })
            ->exists();
    }
    private function ensureDefaultPasswordColumnIfAvailable(): void
    {
        if (method_exists(User::class, 'ensureDefaultPasswordColumn')) {
            User::ensureDefaultPasswordColumn();
        }
    }
    private function generate_pd(){
        $this->ensureDefaultPasswordColumnIfAvailable();
        $insert = 0;
        $role = Role::where('name', 'siswa')->first();
        $adminRole = Role::where('name', 'admin')->first();
        PesertaDidik::where(function($query){
            $query->whereDoesntHave('pd_keluar', function($query){
                $query->where('semester_id', request()->semester_id);
            });
            $query->where('sekolah_id', request()->sekolah_id);
        })->orderBy('peserta_didik_id')->chunk(100, function ($data) use ($role, $adminRole, &$insert) {
            foreach($data as $d){
                $insert++;
                $new_password = strtolower(Str::random(8));
                $user = User::where('peserta_didik_id', $d->peserta_didik_id)->first();
                if(!$user){
                    $user_email = $this->check_email($d, 'peserta_didik_id');
                    $user = User::create([
                        'name' => $d->nama,
						'email' => $user_email,
						'nisn'	=> $d->nisn,
						'password' => bcrypt($new_password),
						'last_sync'	=> now(),
						'sekolah_id'	=> request()->sekolah_id,
						'password_dapo'	=> md5($new_password),
						'peserta_didik_id'	=> $d->peserta_didik_id,
						'default_password' => $new_password,
						'is_default_password' => true,
                    ]);
                } elseif(!$user->email){
                    $user_email = $this->check_email($d, 'peserta_didik_id');
                    $user->email = $user_email;
                    $user->save();
                }
                if(!$d->email){
                    $d->email = $user->email;
                    $d->save();
                }
                $user->removeRole($adminRole, request()->periode_aktif);
                if(!$user->hasRole($role, request()->periode_aktif)){
                    $user->addRole($role, request()->periode_aktif);
                }
            }
        });
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'Pengguna Peserta Didik berhasil diperbaharui',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Pengguna Peserta Didik gagal diperbaharui. Silahkan coba beberapa saat lagi!',
            ];
        }
        return $data;
    }
    private function check_email($user, $field){
        $loggedUser = auth()->user();
        $random = Str::random(8);
		$user->email = ($user->email != $loggedUser->email) ? $user->email : strtolower($random).'@erapor-smk.net';
		$user->email = strtolower($user->email);
        if($field == 'guru_id'){
            $find_user_email = User::where('email', $user->email)->where($field, '<>', $user->ptk_id)->first();
		} else {
            $find_user_email = User::where('email', $user->email)->where($field, '<>', $user->peserta_didik_id)->first();
		}
        $find_user_email = User::where('email', $user->email)->first();
		if($find_user_email){
			$user->email = strtolower($random).'@erapor-smk.net';
		}
        return $user->email;
    }
    public function unduhan(){
        $data = [
            'data' => view('unduhan')->render(),
        ];
        return response()->json($data);
    }
    private function getLastPulldate(){
        $gitPath = base_path('.git/FETCH_HEAD');
        $lastPullDate = NULL;
        if (file_exists($gitPath)) {
            $lastPullTimestamp = filemtime($gitPath);
            $lastPullDate = date("d/m/Y H:i:s", $lastPullTimestamp);
        }
        return $lastPullDate;
    }
    public function changelog(){
        $data = [
            'data' => view('changelog')->render(),
            'lastPullDate' => $this->getLastPulldate(),
        ];
        return response()->json($data);
    }
    public function github(){
        try {
            $url = 'https://api.github.com/repos/eraporsmk/erapor8/commits';
            $response = Http::withOptions([
                'verify' => false,
            ])->withToken(config('app.github_token'))->get($url, [
                'page' => request()->page,
                'per_page' => request()->per_page,
            ]);
            $data = [
                'data' => $response->json(),
                'headers' => $response->headers(),
                'activeTab' => request()->activeTab,
                'url' => $url,
                'lastPullDate' => $this->getLastPulldate(),
            ];
        } catch (\Throwable $th) {
            $data = [
                'data' => [],
                'headers' => [],
                'message' => $th->getMessage(),
            ];
        }
        return response()->json($data);
    }
    public function check_update(){
        $local = getLastCommit();
        $github = getCurrentHead();
        $data = [
            'win' => Str::contains(php_uname('s'), 'Windows'),
            'tersedia' => cekUpdate(),
            'local' => $local,
            'github' => $github,
            'cekDiff' => cekDiff($local, $github),
        ];
        return response()->json($data);
    }
    /**
     * Backup database. Dua jalur, otomatis:
     * 1. pg_dump (spatie/laravel-backup) bila PHP boleh menjalankan program (proc_open) dan pg_dump berhasil —
     *    umumnya Windows/instalasi bawaan.
     * 2. Selain itu (mis. Linux aaPanel yang mematikan proc_open, atau pg_dump tak ditemukan) → App\Services\DumpPostgres:
     *    dump SQL lengkap murni PHP, ZIP berformat sama sehingga tampil di daftar backup yang sama.
     */
    public function proses_backup(){
        Storage::deleteDirectory('app/backup-temp');
        $catatan = [];
        if(function_exists('proc_open')){
            try {
                $exitCode = Artisan::call('backup:run --only-db --disable-notifications');
                $output = Artisan::output();
                $final = array_filter(collect(Str::of($output)->explode("\r\n")->all())->reject(function ($value) {
                    return Str::contains($value, '#');
                })->unique()->all());
                if ($exitCode === 0) {
                    return response()->json([
                        'message' => 'Backup berhasil dijalankan',
                        'output' => $final,
                        'exitCode' => $exitCode,
                    ]);
                }
                $catatan[] = 'pg_dump gagal, dialihkan ke backup PHP.';
            } catch (\Throwable $e) {
                $catatan[] = 'pg_dump tidak bisa dijalankan, dialihkan ke backup PHP.';
            }
        }
        try {
            $hasil = app(DumpPostgres::class)->backupZip(storage_path('app/private/'.$this->folder));
            return response()->json([
                'message' => 'Backup berhasil dijalankan',
                'output' => array_merge($catatan, [
                    'Database: '.$hasil['tabel'].' tabel, '.$hasil['view'].' view, '.number_format($hasil['baris'], 0, ',', '.').' baris data.',
                    'Berkas: '.basename($hasil['zip']).' ('.number_format($hasil['ukuran'] / 1048576, 1, ',', '.').' MB).',
                ]),
                'exitCode' => 0,
            ]);
        } catch (\Throwable $e) {
            Log::error('Backup database (PHP) gagal', ['error' => $e->getMessage()]);
            return response()->json([
                'message' => 'Backup gagal dijalankan',
                'output' => array_merge($catatan, [$e->getMessage()]),
                'exitCode' => 1,
            ]);
        }
    }
    public function upload_restore(BackupArchiveService $backupArchiveService){
        request()->validate(
            [
                'zip_file' => 'required|mimes:zip',
            ],
            [
                'zip_file.required' => 'Berkas Database tidak boleh kosong.',
                'zip_file.mimes' => 'Berkas Database harus berekstensi .ZIP',
            ]
        );
        $validation = $backupArchiveService->validateZip(request()->zip_file->getRealPath());
        if (!$validation['valid']) {
            throw ValidationException::withMessages([
                'zip_file' => [$validation['message']],
            ]);
        }
        $file = request()->zip_file->store($this->folder, 'local');
    }
    public function proses_restore($file){
        $options = [
            '--backup' => $file,
            '--quiet' => true,
        ];
        Artisan::call('backup:restore', $options);
    }
    public function hapus_file(){
        if(Storage::disk('local')->delete(request()->zip_file)){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'Berkas backup berhasil dihapus',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Berkas backup gagal dihapus. Silahkan coba beberapa saat lagi!',
            ];
        }
        return response()->json($data);
    }
    public function status_penilaian(){
        $status_penilaian = StatusPenilaian::where('sekolah_id', request()->sekolah_id)->where('semester_id', request()->semester_id)->first();
        $data = ($status_penilaian && $status_penilaian->status) ? TRUE: FALSE;
        return response()->json($data);
    }
}
