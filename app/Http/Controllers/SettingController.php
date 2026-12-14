<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use App\Services\PasswordBawaan;
use App\Services\FotoSiswa;
use App\Exports\PenggunaExport;
use App\Exports\PenggunaWorkbook;
use App\Models\AnggotaRombel;
use Maatwebsite\Excel\Facades\Excel;
use App\Services\DumpPostgres;
use App\Services\BackupDatabase;
use App\Services\RestoreDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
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
            if($tolak = $this->bukanAdminBackup()){
                return $tolak;
            }
            if(!Storage::disk('local')->exists($this->folder)){
                Storage::disk('local')->makeDirectory($this->folder, 0777, true, true);
            }
            // Terbaru di atas, dengan asal berkas (sebelum app:update / sebelum restore / unggahan / manual).
            $array = [];
            foreach(app(BackupDatabase::class)->daftar() as $file){
                $array[] = [
                    'fileName' => $this->folder.'/'.$file['nama'],
                    'nama' => $file['nama'],
                    'asal' => $file['asal'],
                    'fileSize' => $this->bytesToMB($file['ukuran']),
                    'fileDate' => date('Y-m-d H:i:s', $file['waktu']),
                    'waktu' => $file['waktu'],
                ];
            }
            // Backup terakhir dari database INI (bukan berkas unggahan), untuk peringatan sebelum restore.
            $terakhir = collect($array)->first(fn ($f) => $f['asal'] !== 'Unggahan');
            $data = [
                'files' => $array,
                'path' => base_path(),
                'folder' => $this->folder,
                'db' => [
                    'driver' => config('database.default'),
                    'database' => config('database.connections.'.config('database.default').'.database'),
                    'host' => config('database.connections.'.config('database.default').'.host'),
                    'username' => config('database.connections.'.config('database.default').'.username'),
                ],
                'backupTerakhir' => $terakhir,
                'sekarang' => time(),
                'batasUnggah' => $this->batasUnggah(),
                'batasBerkas' => self::BATAS_BERKAS_RESTORE,
                'server' => rescue(fn () => app(RestoreDatabase::class)->server(), null, false),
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
                })->orderBy('semester_id', 'DESC')->get(),
                'tanggal_rapor' => get_setting('tanggal_rapor', request()->sekolah_id, request()->semester_id),
                'tanggal_rapor_kelas_akhir' => get_setting('tanggal_rapor_kelas_akhir', request()->sekolah_id, request()->semester_id),
                'kepala_sekolah' => ($sekolah->kepala_sekolah) ? $sekolah->kepala_sekolah->guru_id : $sekolah->guru_id,
                'jabatan' => get_setting('jabatan', request()->sekolah_id, request()->semester_id),
                'zona' => get_setting('zona', request()->sekolah_id),
                // Tanda tangan: TTD kepsek di cover & TTD wali kelas di rapor bawaan MENYALA ('0' = mati)
                'ttd_kepsek_cover' => get_setting('ttd_kepsek_cover', request()->sekolah_id) !== '0',
                'ttd_walas_rapor' => get_setting('ttd_walas_rapor', request()->sekolah_id) !== '0',
                // Lembar Keterangan Pindah Sekolah (rapor pelengkap): bawaan MATI
                'pindah_ttd_kepsek' => get_setting('pindah_ttd_kepsek', request()->sekolah_id) === '1',
                'pindah_nama_kepsek' => get_setting('pindah_nama_kepsek', request()->sekolah_id) === '1',
                // Pas foto di cover (identitas peserta didik): tampil/tidak + ukuran & geser (mm)
                'foto_rapor' => FotoSiswa::tampilDiRapor(request()->sekolah_id),
                'foto_cover' => FotoSiswa::aturCover(request()->sekolah_id),
                'foto_cover_bawaan' => FotoSiswa::COVER_BAWAAN,
                'foto_cover_batas' => FotoSiswa::COVER_BATAS,
                'contoh_cover' => $this->contohCover(request()->sekolah_id, request()->semester_id),
                // Pas foto di transkrip nilai: bawaan mati
                'transkrip_foto' => FotoSiswa::tampilDiTranskrip(request()->sekolah_id),
                'transkrip_foto_atur' => FotoSiswa::aturTranskrip(request()->sekolah_id),
                'transkrip_foto_bawaan' => FotoSiswa::TRANSKRIP_BAWAAN,
                'transkrip_foto_batas' => FotoSiswa::TRANSKRIP_BATAS,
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
        // TTD kepala sekolah & ukuran/margin-nya berlaku per TAHUN PELAJARAN (Ganjil & Genap sama) — lihat
        // setting_per_tahun() di functions.php. Dulu per semester: semester Genap harus unggah & atur ulang.
        if($request->ttd_kepsek){
            $ttd_kepsek = $request->ttd_kepsek->store('images', 'public');
            simpan_setting_per_tahun('ttd_kepsek', $request->sekolah_id, $request->semester_aktif, '/storage/images/'.basename($ttd_kepsek));
        }
        foreach(['ttd_tinggi', 'ttd_lebar', 'ttd_top', 'ttd_left'] as $kunci){
            simpan_setting_per_tahun($kunci, $request->sekolah_id, $request->semester_aktif, $request->{$kunci} ?: NULL);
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
        // Togel tanda tangan (per sekolah, tanpa semester): '1' = tampil, '0' = tidak.
        // ttd_kepsek_cover & ttd_walas_rapor bawaan menyala; pindah_* (Keterangan Pindah Sekolah) bawaan mati.
        $this->simpanFotoCover($request);
        $this->simpanFotoTranskrip($request);
        foreach(['ttd_kepsek_cover', 'ttd_walas_rapor', 'pindah_ttd_kepsek', 'pindah_nama_kepsek'] as $kunci){
            if($request->has($kunci)){
                Setting::updateOrCreate(
                    [
                        'key' => $kunci,
                        'sekolah_id' => $request->sekolah_id,
                    ],
                    [
                        'value' => $request->boolean($kunci) ? '1' : '0',
                    ]
                );
            }
        }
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
        // Setelan per tahun (TTD kepala sekolah) + semester_id: hanya tahun pelajaran itu yang dihapus.
        Setting::where('key', request()->data)
            ->when(request()->sekolah_id, fn ($query) => $query->where('sekolah_id', request()->sekolah_id))
            ->when(request()->semester_id && in_array(request()->data, setting_per_tahun(), true),
                fn ($query) => $query->where('semester_id', 'like', substr(request()->semester_id, 0, 4) . '_'))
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
    /**
     * GET api/setting/users — daftar Akses Pengguna. `jenis`: ptk (guru/TU periode aktif) | pd (siswa aktif =
     * anggota rombel reguler semester ini, opsional `rombongan_belajar_id`); tanpa `jenis` = perilaku lama (campur).
     * PD sengaja tidak memakai peran 'siswa': peran tercatat di periode saat akun dibuat, sehingga bisa kosong.
     */
    public function users(){
        $periode = request()->periode_aktif;
        $team = Team::where('name', $periode)->first();
        $cari = trim((string) request()->q);
        $peran = request()->role_id;
        $jenis = request()->jenis;
        $sekolahId = request()->sekolah_id;
        $semesterId = request()->semester_id ?: Semester::where('nama', $periode)->value('semester_id');
        $urut = in_array(request()->sortby, ['name', 'email', 'nuptk', 'nisn'], true) ? request()->sortby : 'name';
        $arah = strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc';
        $data = User::with(['roles' => function($query) use ($team){
            $query->wherePivot('team_id', $team?->id);
        }])->where('sekolah_id', $sekolahId)
        ->when($jenis === 'pd', fn ($query) => $query->whereIn('peserta_didik_id',
            $this->anggotaAktif($sekolahId, $semesterId, request()->rombongan_belajar_id)->select('anggota_rombel.peserta_didik_id')))
        ->when($jenis === 'ptk', fn ($query) => $query->whereHasRole(['guru', 'tu'], $periode))
        ->when(!in_array($jenis, ['ptk', 'pd'], true), fn ($query) => $query->whereHasRole(['guru', 'siswa', 'tu'], $periode))
        ->when($jenis !== 'pd' && $peran && $peran !== 'all', fn ($query) => $query->whereHasRole($peran, $periode))
        ->when($cari !== '', function($query) use ($cari){
            $pola = '%' . $cari . '%';
            $query->where(fn ($q) => $q->where('name', 'ILIKE', $pola)->orWhere('nuptk', 'ILIKE', $pola)
                ->orWhere('nisn', 'ILIKE', $pola)->orWhere('email', 'ILIKE', $pola));
        })->orderBy($urut, $arah)->paginate(request()->per_page);
        $kelas = $jenis === 'pd'
            ? $this->anggotaAktif($sekolahId, $semesterId)->whereIn('anggota_rombel.peserta_didik_id', $data->getCollection()->pluck('peserta_didik_id'))
                ->pluck('r.nama', 'anggota_rombel.peserta_didik_id')
            : collect();
        $data->getCollection()->each(function ($user) use ($kelas) {
            $user->password_bawaan = $this->passwordBawaan($user->password, $user->default_password);
            $user->kelas = $kelas[$user->peserta_didik_id] ?? null;
            $user->makeHidden('password');
        });
        $roles = Role::whereNotIn('id', [1,2,6])->get();
        $hasil = ['status' => 'success', 'data' => $data, 'roles' => $roles];
        if (in_array($jenis, ['ptk', 'pd'], true)) {
            // Ringkasan untuk tab & pilihan rombel (ringan: 3 query agregat)
            $aktif = $this->anggotaAktif($sekolahId, $semesterId);
            $berakun = User::where('sekolah_id', $sekolahId)->whereIn('peserta_didik_id', (clone $aktif)->select('anggota_rombel.peserta_didik_id'));
            $hasil['ringkasan'] = [
                'ptk' => User::where('sekolah_id', $sekolahId)->whereHasRole(['guru', 'tu'], $periode)->count(),
                'pd' => $berakun->count(),
                'pd_aktif' => (clone $aktif)->distinct()->count('anggota_rombel.peserta_didik_id'),
            ];
            $hasil['rombel'] = RombonganBelajar::where('sekolah_id', $sekolahId)->where('semester_id', $semesterId)
                ->where('jenis_rombel', 1)->withCount('anggota_rombel')->orderBy('tingkat')->orderBy('nama')
                ->get(['rombongan_belajar_id', 'nama', 'tingkat'])
                ->map(fn ($r) => ['value' => $r->rombongan_belajar_id, 'nama' => $r->nama, 'title' => $r->nama . ' (' . $r->anggota_rombel_count . ' siswa)']);
        }
        return response()->json($hasil);
    }
    /**
     * POST api/setting/foto-cover — simpan ukuran/geser pas foto (+ tampil/tidak) cover dan/atau transkrip saja, dipakai
     * tombol "Simpan & Pratinjau PDF" di Pengaturan Umum (tombol Simpan utama juga menyimpannya lewat update()).
     */
    public function foto_cover(Request $request){
        $semester = Semester::find($request->semester_id);
        if(!$semester || !$request->user()->hasRole('admin', $semester->nama)){
            return response()->json(['color' => 'error', 'title' => 'Gagal!', 'text' => 'Hanya Administrator yang boleh mengubah pengaturan ini.'], 403);
        }
        return response()->json([
            'color' => 'success', 'title' => 'Berhasil!', 'text' => 'Ukuran & posisi pas foto disimpan.',
            'foto_cover' => $this->simpanFotoCover($request),
            'transkrip_foto_atur' => $this->simpanFotoTranskrip($request),
        ]);
    }
    /** Simpan setting foto_cover (JSON mm, dirapikan ke batas) & foto_rapor bila dikirim. Mengembalikan nilai tersimpan. */
    private function simpanFotoCover(Request $request): ?array
    {
        return $this->simpanFoto($request, 'foto_rapor', 'foto_cover', [FotoSiswa::class, 'rapikanCover']);
    }
    /** Sama untuk transkrip nilai: transkrip_foto (tampil/tidak) & transkrip_foto_atur (JSON mm). */
    private function simpanFotoTranskrip(Request $request): ?array
    {
        return $this->simpanFoto($request, 'transkrip_foto', 'transkrip_foto_atur', [FotoSiswa::class, 'rapikanTranskrip']);
    }
    private function simpanFoto(Request $request, string $kunciTampil, string $kunciAtur, callable $rapikan): ?array
    {
        if($request->has($kunciTampil)){
            Setting::updateOrCreate(['key' => $kunciTampil, 'sekolah_id' => $request->sekolah_id], ['value' => $request->boolean($kunciTampil) ? '1' : '0']);
        }
        if(!$request->filled($kunciAtur)){
            return null;
        }
        $isi = $request->{$kunciAtur};
        $isi = is_array($isi) ? $isi : json_decode((string) $isi, true);
        $atur = $rapikan(is_array($isi) ? $isi : []);
        Setting::updateOrCreate(['key' => $kunciAtur, 'sekolah_id' => $request->sekolah_id], ['value' => json_encode($atur)]);
        return $atur;
    }
    /** Siswa contoh untuk pratinjau cover: utamakan yang sudah berfoto. */
    private function contohCover(?string $sekolahId, ?string $semesterId): ?array
    {
        $contoh = $this->anggotaAktif($sekolahId, $semesterId)
            ->join('peserta_didik as p', 'p.peserta_didik_id', '=', 'anggota_rombel.peserta_didik_id')
            ->orderByRaw("CASE WHEN p.photo IS NULL OR p.photo = '' THEN 1 ELSE 0 END")->orderBy('r.tingkat', 'desc')->orderBy('p.nama')
            ->first(['p.peserta_didik_id', 'p.nama', 'r.nama as kelas']);
        return $contoh ? ['peserta_didik_id' => $contoh->peserta_didik_id, 'nama' => $contoh->nama, 'kelas' => $contoh->kelas] : null;
    }
    /** Anggota rombel reguler (jenis 1) semester ini di sekolah ini; alias tabel rombel = r. */
    private function anggotaAktif(?string $sekolahId, ?string $semesterId, ?string $rombelId = null)
    {
        return AnggotaRombel::join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'anggota_rombel.rombongan_belajar_id')
            ->where('anggota_rombel.semester_id', $semesterId)->where('r.jenis_rombel', 1)
            ->where('r.sekolah_id', $sekolahId)->whereNull('r.deleted_at')
            ->when($rombelId, fn ($q) => $q->where('r.rombongan_belajar_id', $rombelId));
    }
    /**
     * GET api/setting/unduh-pengguna?data=ptk|pd[&rombongan_belajar_id=] — Excel akun pengguna sekolah admin
     * (pengganti /downloads/pengguna yang dulu terbuka tanpa login padahal berisi password).
     * PD: satu rombel = satu berkas kecil; tanpa rombel = satu berkas, satu sheet per rombel.
     * Password tampil hanya bila masih password bawaan (PasswordBawaan, ber-cache;
     * isi cache akun lama: `php artisan pengguna:cek-password-bawaan`).
     */
    public function unduh_pengguna(){
        $semester = Semester::find(request()->semester_id);
        $admin = request()->user();
        if(!$semester || !$admin->hasRole('admin', $semester->nama)){
            return response()->json(['color' => 'error', 'title' => 'Gagal!', 'text' => 'Hanya Administrator yang boleh mengunduh daftar pengguna.'], 403);
        }
        @set_time_limit(300);
        $sekolah = Sekolah::find($admin->sekolah_id);
        $namaSekolah = $sekolah->nama ?? 'Sekolah';
        $subjudul = $namaSekolah . ' · Tahun Pelajaran ' . $semester->nama;
        $kolomUser = ['user_id', 'name', 'email', 'nuptk', 'nisn', 'password', 'default_password', 'guru_id', 'peserta_didik_id'];
        $status = function ($user) {
            if (!$user) {
                return ['', 'Belum punya akun (Generate Akun PD)'];
            }
            if (!$user->default_password) {
                return ['', 'Belum ada password bawaan'];
            }
            return PasswordBawaan::cek($user->password, $user->default_password)
                ? [$user->default_password, 'Password bawaan']
                : ['', 'Sudah diganti pengguna'];
        };
        $catatan = 'Password hanya ditampilkan untuk akun yang belum mengganti password bawaan. Akun "Sudah diganti pengguna" '
            . 'dapat direset dari Pengaturan → Akses Pengguna. Simpan berkas ini dengan aman karena berisi password.';
        $berkas = fn (string $bagian) => str_replace(['/', '\\'], '-', "Akun {$bagian} - {$namaSekolah} - {$semester->nama}") . '.xlsx';

        if (request()->data !== 'pd') {
            $users = User::where('sekolah_id', $admin->sekolah_id)->whereHasRole(['guru', 'tu'], $semester->nama)->get($kolomUser);
            $tu = User::where('sekolah_id', $admin->sekolah_id)->whereHasRole('tu', $semester->nama)->pluck('user_id')->flip();
            $wali = RombonganBelajar::where('sekolah_id', $admin->sekolah_id)->where('semester_id', $semester->semester_id)
                ->where('jenis_rombel', 1)->whereNotNull('guru_id')->orderBy('nama')->get(['guru_id', 'nama'])
                ->groupBy('guru_id')->map(fn ($r) => $r->pluck('nama')->implode(', '));
            $baris = $users->sortBy(fn ($u) => mb_strtolower($u->name))->map(function ($u) use ($tu, $wali, $status) {
                [$password, $ket] = $status($u);
                $peran = isset($tu[$u->user_id]) ? 'Tenaga Kependidikan' : 'Guru';
                if ($u->guru_id && isset($wali[$u->guru_id])) {
                    $peran .= ' · Wali Kelas ' . $wali[$u->guru_id];
                }
                return [$u->name, $u->nuptk, $peran, $u->email, $password, $ket];
            })->values()->all();
            $bawaan = collect($baris)->filter(fn ($r) => $r[4] !== '')->count();
            Log::info('Unduh akun pengguna', ['admin' => $admin->email, 'jenis' => 'PTK', 'jumlah' => count($baris)]);
            return Excel::download(new PenggunaExport('DAFTAR AKUN PTK', $subjudul, [
                ['label' => 'Nama', 'lebar' => 36], ['label' => 'NUPTK', 'lebar' => 20], ['label' => 'Peran', 'lebar' => 28],
                ['label' => 'Username / Email', 'lebar' => 34], ['label' => 'Password', 'lebar' => 16], ['label' => 'Keterangan', 'lebar' => 34],
            ], $baris, $catatan, 4, count($baris) . ' PTK · ' . $bawaan . ' masih memakai password bawaan', 'Akun PTK'), $berkas('PTK'));
        }

        // PD = siswa aktif (anggota rombel reguler semester ini), termasuk yang belum punya akun.
        $siswa = $this->anggotaAktif($admin->sekolah_id, $semester->semester_id, request()->rombongan_belajar_id)
            ->join('peserta_didik as p', 'p.peserta_didik_id', '=', 'anggota_rombel.peserta_didik_id')
            ->get(['anggota_rombel.peserta_didik_id', 'r.nama as kelas', 'r.tingkat', 'p.nama', 'p.no_induk', 'p.nisn'])
            ->unique('peserta_didik_id');
        if ($siswa->isEmpty()) {
            return response()->json(['color' => 'warning', 'title' => 'Kosong', 'text' => 'Tidak ada siswa aktif pada pilihan ini.'], 404);
        }
        $akun = User::where('sekolah_id', $admin->sekolah_id)->whereIn('peserta_didik_id', $siswa->pluck('peserta_didik_id')->all())
            ->get($kolomUser)->keyBy('peserta_didik_id');
        $kolom = [
            ['label' => 'Nama', 'lebar' => 36], ['label' => 'NISN', 'lebar' => 14], ['label' => 'NIS', 'lebar' => 12],
            ['label' => 'Username / Email', 'lebar' => 32], ['label' => 'Password', 'lebar' => 14], ['label' => 'Keterangan', 'lebar' => 34],
        ];
        $lembar = $siswa->sortBy(fn ($k) => [(int) $k->tingkat, $k->kelas, mb_strtolower($k->nama)])->groupBy('kelas')
            ->map(function ($anggota, $kelas) use ($akun, $status, $kolom, $subjudul, $catatan) {
                $baris = $anggota->map(function ($k) use ($akun, $status) {
                    $u = $akun[$k->peserta_didik_id] ?? null;
                    [$password, $ket] = $status($u);
                    return [$k->nama, $k->nisn ?: $u?->nisn, $k->no_induk, $u?->email, $password, $ket];
                })->values()->all();
                $berakun = collect($baris)->filter(fn ($r) => $r[3])->count();
                $ringkasan = count($baris) . ' siswa · ' . $berakun . ' punya akun'
                    . (count($baris) > $berakun ? ' · ' . (count($baris) - $berakun) . ' belum punya akun' : '');
                return new PenggunaExport('DAFTAR AKUN PESERTA DIDIK — KELAS ' . $kelas, $subjudul, $kolom, $baris, $catatan, 4, $ringkasan, $kelas);
            })->values()->all();
        Log::info('Unduh akun pengguna', ['admin' => $admin->email, 'jenis' => 'PD', 'rombel' => count($lembar), 'jumlah' => $siswa->count()]);
        return count($lembar) === 1
            ? Excel::download($lembar[0], $berkas('PD - ' . $siswa->first()->kelas))
            : Excel::download(new PenggunaWorkbook($lembar), $berkas('PD - Semua Rombel'));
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
        $hash = bcrypt($password);
        PasswordBawaan::ingat($hash, $password, true);
        $jumlah = User::where('sekolah_id', $admin->sekolah_id)
            ->whereNotNull('guru_id')
            ->where('user_id', '<>', $admin->user_id)
            ->whereHasRole(['guru', 'tu'], $semester->nama)
            ->update([
                'password' => $hash,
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
            $text_success = 'Password pengguna berhasil direset';
            $text_failed = 'Password pengguna gagal direset.';
            if(!$user->default_password){
                $user->default_password = strtolower(Str::random(8));
            }
            $user->password = bcrypt($user->default_password);
            $update = $user->save();
            PasswordBawaan::ingat($user->password, $user->default_password, true);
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
                    ]);
                    PasswordBawaan::ingat($user->password, $new_password, true);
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
                $find_mapel_pkl = Pembelajaran::where('guru_id', $d->guru_id)->where('semester_id', request()->semester_id)->where('mata_pelajaran_id', 800001000)->first();
                if($find_mapel_pkl){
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
    private function generate_pd(){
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
                    ]);
                    PasswordBawaan::ingat($user->password, $new_password, true);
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
        if($tolak = $this->bukanAdminBackup()){
            return $tolak;
        }
        try {
            $hasil = app(BackupDatabase::class)->jalankan();
            return response()->json([
                'message' => 'Backup berhasil dijalankan',
                'output' => array_merge($hasil['catatan'], $hasil['output'], [
                    'Berkas: '.basename($hasil['berkas']).' ('.number_format($hasil['ukuran'] / 1048576, 1, ',', '.').' MB, lewat '.$hasil['jalur'].').',
                ]),
                'exitCode' => 0,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Backup gagal dijalankan',
                'output' => array_values(array_filter(explode("\n", $e->getMessage()))),
                'exitCode' => 1,
            ]);
        }
    }
    /** Batas ukuran berkas backup yang boleh diunggah. Diunggah per potongan, jadi tidak tergantung batas php.ini. */
    private const BATAS_BERKAS_RESTORE = 500 * 1048576;

    /** Unggah utuh dalam satu permintaan (cara lama; halaman kini memakai unggah_potongan). */
    public function upload_restore(){
        if($tolak = $this->bukanAdminBackup()){
            return $tolak;
        }
        $unggahan = request()->file('zip_file');
        if($unggahan && !$unggahan->isValid()){
            $pesan = $this->pesanGagalUnggah($unggahan);
            return response()->json(['message' => $pesan, 'errors' => ['zip_file' => [$pesan]]], 422);
        }
        request()->validate(
            ['zip_file' => 'required|file|mimes:zip'],
            [
                'zip_file.required' => 'Berkas belum dipilih, atau ukurannya melebihi batas unggah server ('.$this->bytesToMB($this->batasUnggah()).' MB).',
                'zip_file.mimes' => 'Berkas Database harus berekstensi .ZIP',
            ]
        );
        $nama = $this->namaUnggahan(request()->file('zip_file')->getClientOriginalName());
        request()->file('zip_file')->storeAs($this->folder, $nama, 'local');
        return $this->hasilPeriksaUnggahan(Storage::disk('local')->path($this->folder.'/'.$nama), $nama);
    }
    /**
     * POST api/setting/unggah-potongan — unggah berkas backup PER POTONGAN (maks. 500 MB total), sehingga tidak
     * dibatasi upload_max_filesize/post_max_size server. Browser mengirim potongan berurutan beserta offset-nya;
     * bila offset tidak cocok (koneksi putus, kirim ulang) server menjawab 409 berisi jumlah byte yang sudah diterima,
     * dan browser melanjutkan dari situ. Potongan terakhir → berkas dipindah ke folder backup lalu DIPERIKSA.
     */
    public function unggah_potongan(){
        if($tolak = $this->bukanAdminBackup()){
            return $tolak;
        }
        request()->validate(
            [
                'id' => ['required', 'regex:/^[a-f0-9]{32}$/'],
                'nama' => 'required|string|max:255',
                'ukuran' => 'required|integer|min:1|max:'.self::BATAS_BERKAS_RESTORE,
                'offset' => 'required|integer|min:0',
            ],
            ['ukuran.max' => 'Ukuran berkas melebihi batas '.intdiv(self::BATAS_BERKAS_RESTORE, 1048576).' MB.']
        );
        if(!preg_match('/\.zip$/i', request()->nama)){
            return response()->json(['message' => 'Berkas harus berekstensi .zip (hasil Backup e-Rapor).'], 422);
        }
        $folder = storage_path('app/unggah-sementara');
        File::ensureDirectoryExists($folder, 0775);
        foreach(glob($folder.'/*.part') ?: [] as $lama){
            if(filemtime($lama) < time() - 86400){
                @unlink($lama); // unggahan terbengkalai lebih dari sehari
            }
        }
        $bagian = $folder.DIRECTORY_SEPARATOR.request()->id.'.part';
        $ukuran = (int) request()->ukuran;
        $diterima = is_file($bagian) ? filesize($bagian) : 0;
        if((int) request()->offset !== $diterima){
            return response()->json(['message' => 'Melanjutkan dari byte '.$diterima.'.', 'diterima' => $diterima], 409);
        }
        $potongan = request()->file('potongan');
        if(!$potongan || !$potongan->isValid()){
            $terlaluBesar = !$potongan || in_array($potongan->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            $pesan = $potongan ? $this->pesanGagalUnggah($potongan) : 'Potongan berkas tidak sampai ke server.';
            // 413 → browser memperkecil ukuran potongan lalu mengirim ulang.
            return response()->json(['message' => $pesan, 'diterima' => $diterima], $terlaluBesar ? 413 : 422);
        }
        if($diterima + $potongan->getSize() > $ukuran){
            @unlink($bagian);
            return response()->json(['message' => 'Ukuran berkas tidak cocok, unggah ulang dari awal.'], 422);
        }
        $masuk = fopen($potongan->getRealPath(), 'rb');
        $keluar = fopen($bagian, 'ab');
        $tersalin = ($masuk && $keluar) ? stream_copy_to_stream($masuk, $keluar) : false;
        $masuk && fclose($masuk);
        $keluar && fclose($keluar);
        clearstatcache(true, $bagian);
        if($tersalin === false){
            return response()->json(['message' => 'Server tidak bisa menyimpan potongan berkas (ruang disk penuh?).', 'diterima' => $diterima], 422);
        }
        $diterima = filesize($bagian);
        if($diterima < $ukuran){
            return response()->json(['diterima' => $diterima]);
        }
        $nama = $this->namaUnggahan(request()->nama);
        $tujuan = Storage::disk('local')->path($this->folder.'/'.$nama);
        File::ensureDirectoryExists(dirname($tujuan), 0775);
        if(!@rename($bagian, $tujuan)){
            @copy($bagian, $tujuan);
            @unlink($bagian);
        }
        return $this->hasilPeriksaUnggahan($tujuan, $nama);
    }
    /** POST api/setting/periksa-restore — isi berkas + kecocokan dengan server database (tanpa mengubah apa pun). */
    public function periksa_restore(){
        if($tolak = $this->bukanAdminBackup()){
            return $tolak;
        }
        if(!$path = $this->berkasBackup(request()->berkas)){
            return response()->json(['message' => 'Berkas backup tidak ditemukan.'], 404);
        }
        $restore = app(RestoreDatabase::class);
        try {
            $info = $restore->periksa(Storage::disk('local')->path($path));
            $server = $restore->server();
            return response()->json(['info' => $info, 'server' => $server, 'masalah' => $restore->kecocokan($info, $server)]);
        } catch (\Throwable $e) {
            $galat = $restore->jelaskan($e, 'periksa');
            return response()->json(['message' => $galat->judul, 'galat' => $galat->keArray()], 422);
        }
    }
    /**
     * POST api/setting/proses-restore — restore database (atau UJI restore: uji=1, jalan penuh lalu dibatalkan) dari
     * berkas di folder backup (Admin). Progres ditulis ke storage/app/restore-status/{id}.json dan dibaca browser lewat
     * GET api/restore-status/{id} (tanpa login: selama restore tabel token ikut diganti). Penggantian isi berjalan dalam
     * satu transaksi; gagal = dibatalkan otomatis (lihat App\Services\RestoreDatabase). Tetap berjalan walau browser
     * ditutup.
     */
    public function proses_restore(){
        if($tolak = $this->bukanAdminBackup()){
            return $tolak;
        }
        $uji = request()->boolean('uji');
        request()->validate(
            [
                'id' => ['required', 'regex:/^[a-f0-9]{32}$/'],
                'berkas' => 'required|string',
                'konfirmasi' => $uji ? 'nullable' : 'required|in:RESTORE',
                'backup_dulu' => 'boolean',
            ],
            [
                'konfirmasi.required' => 'Ketik RESTORE untuk melanjutkan.',
                'konfirmasi.in' => 'Ketik RESTORE (huruf besar) untuk melanjutkan.',
            ]
        );
        if(!$path = $this->berkasBackup(request()->berkas)){
            return response()->json(['message' => 'Berkas backup tidak ditemukan.'], 404);
        }
        $berkasStatus = $this->berkasStatusRestore(request()->id);
        if(is_file($berkasStatus)){
            return response()->json(['message' => 'ID restore sudah dipakai, muat ulang halaman.'], 422);
        }
        // Status lama (lebih dari 7 hari) dibersihkan.
        foreach(glob(dirname($berkasStatus).'/*.json') ?: [] as $lama){
            if(filemtime($lama) < time() - 7 * 86400){
                @unlink($lama);
            }
        }
        ignore_user_abort(true);
        set_time_limit(0);
        $backupDulu = !$uji && request()->boolean('backup_dulu', true);
        $status = [
            'id' => request()->id,
            'uji' => $uji,
            'status' => 'berjalan',
            'tahap' => 'mulai',
            'persen' => 0,
            'pesan' => $uji ? 'Memulai uji restore ...' : 'Memulai restore ...',
            'langkah' => [],
            'berkas' => basename($path),
            'backup_dulu' => $backupDulu,
            'cadangan' => null,
            'peringatan' => null,
            'galat' => null,
            'mulai' => time(),
            'diperbarui' => time(),
        ];
        $tulis = function (array $ubah) use (&$status, $berkasStatus) {
            $status = array_merge($status, $ubah, ['diperbarui' => time()]);
            @file_put_contents($berkasStatus, json_encode($status), LOCK_EX);
        };
        $tulis([]);
        Log::warning($uji ? 'Uji restore database lewat web dimulai' : 'Restore database lewat web dimulai',
            ['admin' => request()->user()->email, 'berkas' => basename($path), 'backup_dulu' => $backupDulu]);
        $restore = app(RestoreDatabase::class);
        try {
            $hasil = $restore->jalankan(Storage::disk('local')->path($path), $backupDulu, function (string $tahap, int $persen, string $pesan) use (&$status, $tulis, $restore) {
                $langkah = $status['langkah'];
                // Riwayat: setiap pesan, kecuali pembaruan persentase yang berulang.
                if(!preg_match('/\.\.\. \d+%/', $pesan)){
                    $langkah[] = ['waktu' => date('H:i:s'), 'teks' => $pesan];
                }
                $tulis(['tahap' => $tahap, 'persen' => $persen, 'pesan' => $pesan, 'langkah' => array_slice($langkah, -40), 'cadangan' => $restore->cadangan ? basename($restore->cadangan) : null]);
            }, $uji);
            $tulis([
                'status' => 'berhasil',
                'tahap' => 'selesai',
                'persen' => 100,
                'pesan' => $uji
                    ? 'Uji restore berhasil dalam '.$hasil['durasi'].' detik: berkas ini aman untuk di-restore. Database TIDAK diubah.'
                    : 'Restore berhasil dalam '.$hasil['durasi'].' detik. Semua pengguna perlu login ulang.',
                'server' => $hasil['server'],
                'cadangan' => $hasil['cadangan'] ? basename($hasil['cadangan']) : null,
                'peringatan' => $hasil['update_ok'] ? null : $hasil['update_pesan'],
            ]);
        } catch (\Throwable $e) {
            $galat = $restore->jelaskan($e, $status['tahap']);
            $tulis([
                'status' => 'gagal',
                'pesan' => $galat->judul,
                'galat' => $galat->keArray(),
                'cadangan' => $restore->cadangan ? basename($restore->cadangan) : null,
            ]);
            Log::error($uji ? 'Uji restore database gagal' : 'Restore database lewat web gagal', ['berkas' => basename($path), 'error' => $e->getMessage()]);
        }
        return response()->json($status);
    }
    /** GET api/restore-status/{id} — progres restore (tanpa login & tanpa database; id acak 32 karakter). */
    public function status_restore($id){
        if(!preg_match('/^[a-f0-9]{32}$/', $id) || !is_file($berkas = $this->berkasStatusRestore($id))){
            return response()->json(['message' => 'Status restore tidak ditemukan.'], 404);
        }
        $status = json_decode((string) @file_get_contents($berkas), true) ?: [];
        // Masih "berjalan" tetapi kunci restore bebas = prosesnya sudah mati (server dimatikan / proses dihentikan).
        // Kunci berkas dilepas sistem operasi saat proses mati, jadi tidak perlu menunggu lama.
        $kunciBebas = false;
        if(($status['status'] ?? '') === 'berjalan' && time() - ($status['diperbarui'] ?? 0) > 15
            && ($h = @fopen(storage_path('app/restore.lock'), 'c'))){
            if(flock($h, LOCK_EX | LOCK_NB)){
                $kunciBebas = true;
                flock($h, LOCK_UN);
            }
            fclose($h);
        }
        if(($status['status'] ?? '') === 'berjalan' && ($kunciBebas || time() - ($status['diperbarui'] ?? 0) > 1800)){
            $status['pesan_terakhir'] = ($status['persen'] ?? 0).'% — '.($status['pesan'] ?? '');
            // Buka kembali aplikasi yang ditinggal dalam mode pemeliharaan oleh restore yang mati (bukan oleh app:update).
            $dibuka = false;
            if($kunciBebas && is_file(RestoreDatabase::penandaTurun())){
                try {
                    $dibuka = Artisan::call('up') === 0;
                } catch (\Throwable) {
                    // tetap tampilkan saran manual
                }
                @unlink(RestoreDatabase::penandaTurun());
            }
            $berubah = ($status['tahap'] ?? '') === 'update';
            $status['status'] = 'terhenti';
            $status['pesan'] = 'Proses restore terhenti di tengah jalan';
            $status['galat'] = [
                'judul' => 'Proses restore terhenti di tengah jalan',
                'penjelasan' => 'Proses di server berhenti sebelum selesai (batas waktu PHP-FPM, server dimatikan, atau proses dihentikan). '
                    .($berubah
                        ? 'Isi database SUDAH diganti; yang terhenti adalah penyesuaian versi (app:update) sesudahnya.'
                        : 'PostgreSQL membatalkan penggantian isi yang belum selesai, sehingga database tidak berubah.')
                    .($dibuka ? ' e-Rapor sudah dibuka kembali otomatis.' : ''),
                'saran' => array_values(array_filter([
                    $berubah ? 'Jalankan di server: php artisan app:update --db-lewat' : null,
                    $dibuka ? null : 'Bila e-Rapor masih menampilkan "sedang pemeliharaan", jalankan di server: php artisan up',
                    $berubah ? null : 'Ulangi lewat CMD (tanpa batas waktu): php artisan app:restore-backup',
                    'Bila sering terhenti lewat halaman, naikkan request_terminate_timeout PHP-FPM (mis. 600), atau selalu restore lewat CMD.',
                ])),
                'teknis' => 'Terakhir: '.($status['pesan_terakhir'] ?? ''),
                'berubah' => $berubah,
            ];
        }
        return response()->json($status);
    }
    private function berkasStatusRestore(string $id): string
    {
        $folder = storage_path('app/restore-status');
        if(!is_dir($folder)){
            @mkdir($folder, 0775, true);
        }
        return $folder.DIRECTORY_SEPARATOR.$id.'.json';
    }
    /** Periksa berkas yang baru diunggah; tidak layak → dihapus dan alasannya dikembalikan. */
    private function hasilPeriksaUnggahan(string $path, string $nama)
    {
        $restore = app(RestoreDatabase::class);
        try {
            $info = $restore->periksa($path);
        } catch (\Throwable $e) {
            @unlink($path);
            $galat = $restore->jelaskan($e, 'periksa');
            $pesan = $galat->judul.': '.$galat->penjelasan;
            return response()->json(['message' => $pesan, 'galat' => $galat->keArray(), 'errors' => ['zip_file' => [$pesan]]], 422);
        }
        Log::info('Unggah berkas restore database', ['admin' => request()->user()->email, 'berkas' => $nama]);
        $server = null;
        $masalah = [];
        try {
            $server = $restore->server();
            $masalah = $restore->kecocokan($info, $server);
        } catch (\Throwable) {
            // info server hanya pelengkap
        }
        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Berkas diunggah dan diperiksa: layak dipulihkan.',
            'selesai' => true,
            'info' => $info + ['fileName' => $this->folder.'/'.$nama],
            'server' => $server,
            'masalah' => $masalah,
        ]);
    }
    /** unggah-2026-12-14-10-22-31-nama-asli.zip */
    private function namaUnggahan(string $namaAsli): string
    {
        $dasar = pathinfo($namaAsli, PATHINFO_FILENAME);
        return BackupDatabase::AWALAN_UNGGAHAN.now()->format('Y-m-d-H-i-s').'-'.(Str::limit(Str::slug($dasar), 60, '') ?: 'backup').'.zip';
    }
    /** Penyebab gagal unggah yang sebenarnya (bukan selalu "terlalu besar"). */
    private function pesanGagalUnggah($unggahan): string
    {
        return match ($unggahan->getError()) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran potongan melebihi batas unggah server ('.$this->bytesToMB($this->batasUnggah()).' MB).',
            UPLOAD_ERR_PARTIAL => 'Unggahan terputus di tengah jalan. Coba unggah ulang.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Server tidak bisa menyimpan berkas unggahan (folder sementara PHP / upload_tmp_dir tidak bisa ditulis, atau disk penuh).',
            default => 'Berkas gagal diunggah: '.$unggahan->getErrorMessage(),
        };
    }
    /** Batas ukuran satu permintaan unggah di server (byte): terkecil dari upload_max_filesize dan post_max_size. */
    private function batasUnggah(): int
    {
        $byte = function ($nilai) {
            $nilai = trim((string) $nilai);
            $angka = (float) $nilai;
            return (int) match (strtolower(substr($nilai, -1))) {
                'g' => $angka * 1073741824,
                'm' => $angka * 1048576,
                'k' => $angka * 1024,
                default => $angka,
            };
        };
        $batas = array_filter([$byte(ini_get('upload_max_filesize')), $byte(ini_get('post_max_size'))]);
        return $batas ? min($batas) : 0;
    }
    /**
     * Berkas backup database berisi SELURUH data sekolah (termasuk hash password). Semua jalur backup kini hanya
     * untuk Administrator; dulu rute web /downloads/backup/{folder}/{filename} bisa dibuka TANPA LOGIN dan
     * hapus-file bisa menghapus berkas apa pun di storage oleh pengguna mana pun yang login.
     */
    private function bukanAdminBackup()
    {
        $semester = Semester::find(request()->semester_id) ?? Semester::where('periode_aktif', 1)->first();
        if(!$semester || !request()->user()?->hasRole('admin', $semester->nama)){
            return response()->json(['color' => 'error', 'title' => 'Gagal!', 'text' => 'Hanya Administrator yang boleh mengelola backup database.'], 403);
        }
        return null;
    }
    /** Path berkas backup yang sah (hanya nama berkas .zip di folder backup aplikasi), atau null. */
    private function berkasBackup(?string $nama): ?string
    {
        $nama = basename((string) $nama);
        if(!preg_match('/^[\w.\-]+\.zip$/i', $nama)){
            return null;
        }
        $path = $this->folder . '/' . $nama;
        return Storage::disk('local')->exists($path) ? $path : null;
    }
    /** GET api/setting/unduh-backup/{file} — unduh berkas backup (Admin). */
    public function unduh_backup($file){
        if($tolak = $this->bukanAdminBackup()){
            return $tolak;
        }
        if(!$path = $this->berkasBackup($file)){
            return response()->json(['color' => 'error', 'title' => 'Gagal!', 'text' => 'Berkas backup tidak ditemukan.'], 404);
        }
        Log::info('Unduh backup database', ['admin' => request()->user()->email, 'berkas' => $path]);
        return Storage::disk('local')->download($path);
    }
    public function hapus_file(){
        if($tolak = $this->bukanAdminBackup()){
            return $tolak;
        }
        $path = $this->berkasBackup(request()->zip_file);
        if($path && Storage::disk('local')->delete($path)){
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
