<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SistemController;
use App\Http\Controllers\KesiapanRaporController;
use App\Http\Controllers\NilaiEkskulController;
use App\Http\Controllers\AnalisisNilaiController;
use App\Http\Controllers\KetidakhadiranExcelController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SinkronisasiController;
use App\Http\Controllers\PtkController;
use App\Http\Controllers\RombelController;
use App\Http\Controllers\PdController;
use App\Http\Controllers\ReferensiController;
use App\Http\Controllers\PenilaianController;
use App\Http\Controllers\UkkController;
use App\Http\Controllers\ProjekController;
use App\Http\Controllers\WalasController;
use App\Http\Controllers\PklController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\TranskripController;
use App\Http\Controllers\TtdGuruController;

Route::group(['prefix' => 'auth'], function () {
    Route::get('semester', [AuthController::class, 'semester']);
    Route::get('/allow-register', [AuthController::class, 'allow_register']);
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('reset-password', [AuthController::class, 'reset_password']);
    Route::post('get-email', [AuthController::class, 'get_email']); 
    Route::group(['middleware' => 'auth:sanctum'], function() {
        Route::get('logout', [AuthController::class, 'logout']);
        Route::get('user', [AuthController::class, 'user']);
        Route::post('user', [AuthController::class, 'user']);
    });
});
Route::group(['prefix' => 'sinkronisasi'], function () {
    Route::post('/synchronizer', [SinkronisasiController::class, 'synchronizer'])->middleware('auth.apikey');
    Route::post('/register', [SinkronisasiController::class, 'register']);
});
// Progres restore database: tanpa login & tanpa database (selama restore tabel token ikut diganti), id acak 32 karakter.
// Dikecualikan dari mode pemeliharaan di bootstrap/app.php.
Route::get('restore-status/{id}', [SettingController::class, 'status_restore'])->where('id', '[a-f0-9]{32}');
Route::group(['middleware' => 'auth:sanctum'], function () {
    Route::group(['prefix' => 'dashboard'], function () {
        Route::get('/', [DashboardController::class, 'index']);
        Route::post('/', [DashboardController::class, 'index']);
        Route::post('/wali', [DashboardController::class, 'wali']);
        Route::post('/wali-matpil', [DashboardController::class, 'wali_matpil']);
        Route::post('/status-penilaian', [DashboardController::class, 'status_penilaian']);
        Route::post('/detil-penilaian', [DashboardController::class, 'detil_penilaian']);
        Route::post('/generate-nilai', [DashboardController::class, 'generate_nilai']);
    });
    Route::group(['prefix' => 'sinkronisasi'], function () {
        Route::get('/', [SinkronisasiController::class, 'index']);
        Route::post('/dapodik', [SinkronisasiController::class, 'proses_sync']);
        Route::get('/hitung/{sekolah_id}', [SinkronisasiController::class, 'hitung']);
        Route::get('/rombongan-belajar', [SinkronisasiController::class, 'rombongan_belajar']);
        Route::post('/matev-rapor', [SinkronisasiController::class, 'matev_rapor']);
        Route::post('/kirim-nilai', [SinkronisasiController::class, 'kirim_nilai']);
        Route::get('/get-matev-rapor', [SinkronisasiController::class, 'get_matev_rapor']);
        Route::get('/erapor', [SinkronisasiController::class, 'erapor']);
        Route::post('/kirim-data', [SinkronisasiController::class, 'kirim_data']);
        Route::get('/nilai-dapodik', [SinkronisasiController::class, 'nilai_dapodik']);
        Route::post('/cek-koneksi', [SinkronisasiController::class, 'cek_koneksi']);
    });
    Route::group(['prefix' => 'setting'], function () {
        Route::get('/', [SettingController::class, 'index']);
        Route::post('/update', [SettingController::class, 'update']);
        Route::get('users', [SettingController::class, 'users']);
        Route::post('detil-user', [SettingController::class, 'detil_user']);
        Route::post('update-user', [SettingController::class, 'update_user']);
        Route::post('update-akses', [SettingController::class, 'update_akses']);
        Route::post('generate-pengguna', [SettingController::class, 'generate_pengguna']);
        Route::post('login-sebagai', [SettingController::class, 'login_sebagai']);
        Route::post('password-ptk', [SettingController::class, 'password_ptk']);
        Route::get('unduh-pengguna', [SettingController::class, 'unduh_pengguna']);
        Route::post('foto-cover', [SettingController::class, 'foto_cover']);
        Route::post('reset-setting', [SettingController::class, 'reset_setting']);
        Route::get('/unduhan', [SettingController::class, 'unduhan']);
        Route::get('/changelog', [SettingController::class, 'changelog']);
        Route::get('/github', [SettingController::class, 'github']);
        Route::get('/check-update', [SettingController::class, 'check_update']);
        Route::post('/proses-update', [SettingController::class, 'proses_update']);
        Route::post('/proses-backup', [SettingController::class, 'proses_backup']);
        Route::get('/unduh-backup/{file}', [SettingController::class, 'unduh_backup']);
        Route::post('/upload-restore', [SettingController::class, 'upload_restore']);
        Route::post('/unggah-potongan', [SettingController::class, 'unggah_potongan']);
        Route::post('/periksa-restore', [SettingController::class, 'periksa_restore']);
        Route::post('/proses-restore', [SettingController::class, 'proses_restore']);
        Route::post('/hapus-file', [SettingController::class, 'hapus_file']);
        Route::post('/status-penilaian', [SettingController::class, 'status_penilaian']);
    });
    Route::get('kesiapan-rapor', [KesiapanRaporController::class, 'index']);
    Route::get('kesiapan-rapor/unduh', [KesiapanRaporController::class, 'unduh']);
    Route::get('kesiapan-rapor/walas', [KesiapanRaporController::class, 'walas']);
    Route::get('analisis-nilai', [AnalisisNilaiController::class, 'index']);
    Route::get('analisis-nilai/unduh', [AnalisisNilaiController::class, 'unduh']);
    Route::get('nilai-ekskul', [NilaiEkskulController::class, 'index']);
    Route::get('nilai-ekskul/siswa', [NilaiEkskulController::class, 'siswa']);
    Route::post('nilai-ekskul/simpan', [NilaiEkskulController::class, 'simpan']);
    Route::group(['prefix' => 'sistem'], function () {
        Route::get('/kesehatan', [SistemController::class, 'kesehatan']);
        Route::get('/data-ganda', [SistemController::class, 'data_ganda']);
        Route::get('/log', [SistemController::class, 'log']);
        Route::get('/log/baca', [SistemController::class, 'baca_log']);
        Route::get('/log/unduh', [SistemController::class, 'unduh_log']);
        Route::post('/log/kosongkan', [SistemController::class, 'kosongkan_log']);
    });
    Route::group(['prefix' => 'referensi'], function () {
        Route::group(['prefix' => 'ptk'], function () {
            Route::get('/', [PtkController::class, 'index']);
            Route::post('/detil', [PtkController::class, 'show']);
            Route::post('/update', [PtkController::class, 'update']);
            Route::post('/upload', [PtkController::class, 'upload']);
            Route::post('/simpan', [PtkController::class, 'simpan']);
            Route::post('/hapus', [PtkController::class, 'hapus']);
        });
        Route::group(['prefix' => 'rombongan-belajar'], function () {
            Route::get('/', [RombelController::class, 'index']);
            Route::post('/pembelajaran', [RombelController::class, 'pembelajaran']);
            Route::post('/simpan-pembelajaran', [RombelController::class, 'simpan_pembelajaran']);
            Route::post('/hapus-pembelajaran', [RombelController::class, 'hapus_pembelajaran']);
            Route::post('/anggota-rombel', [RombelController::class, 'anggota_rombel']);
            Route::post('/hapus-anggota-rombel', [RombelController::class, 'hapus_anggota_rombel']);
            Route::post('/hapus', [RombelController::class, 'hapus']);
        });
        Route::group(['prefix' => 'pd'], function () {
            Route::get('/', [PdController::class, 'index']);
            Route::get('/detil/{id}', [PdController::class, 'show']);
            Route::post('/update', [PdController::class, 'update']);
            Route::get('/foto-info', [PdController::class, 'foto_info']);
            Route::post('/foto-setelan', [PdController::class, 'foto_setelan']);
            Route::post('/upload-foto', [PdController::class, 'upload_foto']);
        });
        Route::get('/mata-pelajaran', [ReferensiController::class, 'index']);
        Route::group(['prefix' => 'ekstrakurikuler'], function () {
            Route::get('/', [ReferensiController::class, 'ekstrakurikuler']);
        });
        Route::group(['prefix' => 'dudi'], function () {
            Route::get('/', [ReferensiController::class, 'dudi']);
            Route::post('/detil-dudi', [ReferensiController::class, 'detil_dudi']);
            Route::post('/anggota-prakerin', [ReferensiController::class, 'anggota_prakerin']);
        });
        Route::group(['prefix' => 'get-data'], function () {
            Route::post('/', [ReferensiController::class, 'get_data']);
        });
        Route::group(['prefix' => 'kompetensi-dasar'], function () {
            Route::get('/', [ReferensiController::class, 'kompetensi_dasar']);
            Route::post('/save', [ReferensiController::class, 'save_kd']);
            Route::post('/update', [ReferensiController::class, 'update_kd']);
        });
        Route::group(['prefix' => 'capaian-pembelajaran'], function () {
            Route::get('/', [ReferensiController::class, 'capaian_pembelajaran']);
            Route::post('/save', [ReferensiController::class, 'save_cp']);
            Route::post('/update', [ReferensiController::class, 'update_cp']);
        });
        Route::group(['prefix' => 'tujuan-pembelajaran'], function () {
            Route::get('/', [ReferensiController::class, 'tujuan_pembelajaran']);
            Route::post('/delete', [ReferensiController::class, 'hapus_tp']);
            Route::post('/save', [ReferensiController::class, 'save_tp']);
            Route::post('/cek-tp', [ReferensiController::class, 'cek_tp']);
        });
        Route::group(['prefix' => 'bobot-penilaian'], function () {
            Route::get('/', [ReferensiController::class, 'bobot_penilaian']);
            Route::post('/', [ReferensiController::class, 'bobot_penilaian']);
        });
        Route::group(['prefix' => 'ukk'], function () {
            Route::get('/', [ReferensiController::class, 'ukk']);
            Route::post('/update', [ReferensiController::class, 'update_ukk']);
            Route::post('/save', [ReferensiController::class, 'save_ukk']);
        });
        Route::get('/sikap', [ReferensiController::class, 'sikap']);
    });
    Route::group(['prefix' => 'penilaian'], function () {
        Route::post('/get-cp', [PenilaianController::class, 'get_cp']);
        Route::post('/get-nilai-akhir', [PenilaianController::class, 'get_nilai_akhir']);
        Route::post('/get-capaian-kompetensi', [PenilaianController::class, 'get_capaian_kompetensi']);
        Route::post('/simpan', [PenilaianController::class, 'simpan']);
        Route::post('/destroy', [PenilaianController::class, 'destroy']);
        Route::get('/nilai-sikap/{id?}', [PenilaianController::class, 'nilai_sikap']);
        Route::post('/upload-nilai', [PenilaianController::class, 'upload_nilai']);
    });
    Route::group(['prefix' => 'ukk'], function () {
        Route::get('/', [UkkController::class, 'index']);
        Route::post('/', [UkkController::class, 'index']);
        Route::post('/save', [UkkController::class, 'save']);
        Route::post('/hapus', [UkkController::class, 'hapus']);
        Route::post('/show', [UkkController::class, 'show']);
    });
    Route::group(['prefix' => 'projek'], function () {
        Route::get('/', [ProjekController::class, 'index']);
        Route::post('/save', [ProjekController::class, 'save']);
        Route::post('/hapus', [ProjekController::class, 'hapus']);
        Route::post('/show', [ProjekController::class, 'show']);
    });
    Route::group(['prefix' => 'walas'], function () {
        Route::get('/', [WalasController::class, 'index']);
        Route::post('/save', [WalasController::class, 'save']);
        Route::post('/get-data', [WalasController::class, 'get_data']);
        Route::post('/hapus', [WalasController::class, 'hapus']);
        Route::get('/ketidakhadiran/template', [KetidakhadiranExcelController::class, 'template']);
        Route::post('/ketidakhadiran/impor', [KetidakhadiranExcelController::class, 'impor']);
    });
    Route::group(['prefix' => 'praktik-kerja-lapangan'], function () {
        Route::get('/', [PklController::class, 'index']);
        Route::post('/get-data', [PklController::class, 'get_data']);
        Route::post('/save', [PklController::class, 'save']);
    });
    Route::group(['prefix' => 'transkrip'], function () {
        Route::get('/', [TranskripController::class, 'index']);
        Route::get('/rombel', [TranskripController::class, 'rombel']);
        Route::get('/siswa', [TranskripController::class, 'siswa']);
        Route::get('/walas', [TranskripController::class, 'walas']); // Wali Kelas: siswa rombelnya sendiri (PDF saja)
        Route::post('/setelan', [TranskripController::class, 'simpan_setelan']);
        Route::get('/nilai', [TranskripController::class, 'nilai']);
        Route::post('/nilai', [TranskripController::class, 'simpan_nilai']);
        Route::post('/impor', [TranskripController::class, 'impor']);
    });
    // Tanda tangan wali kelas di rapor (guru sendiri / Admin semua wali kelas)
    Route::group(['prefix' => 'ttd-guru'], function () {
        Route::get('/', [TtdGuruController::class, 'index']);
        Route::get('/semua', [TtdGuruController::class, 'semua']);
        Route::get('/pratinjau', [TtdGuruController::class, 'pratinjau']);
        Route::post('/unggah', [TtdGuruController::class, 'unggah']);
        Route::post('/setelan', [TtdGuruController::class, 'setelan']);
        Route::post('/hapus', [TtdGuruController::class, 'hapus']);
    });
    Route::group(['prefix' => 'monitoring'], function () {
        Route::get('/', [MonitoringController::class, 'index']);
        Route::post('/get-data', [MonitoringController::class, 'get_data']);
    });
});
