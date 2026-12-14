<?php

namespace App\Http\Controllers;

use App\Models\Semester;
use App\Models\Setting;
use App\Services\BackupDatabase;
use App\Services\CekDataGanda;
use App\Services\RestoreDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pengaturan → Kesehatan & Log (khusus Administrator).
 * - Cek Kesehatan: keadaan instalasi dalam satu layar (versi, database, semester, backup, disk, folder, PHP).
 * - Data Ganda: data dobel hasil sinkron Dapodik (sama dengan php artisan sinkron:cek-ganda).
 * - Log: membaca storage/logs/*.log dari BELAKANG, sehingga berkas ratusan MB tetap terbuka cepat dan hemat memori.
 */
class SistemController extends Controller
{
    /** Batas pemindaian satu permintaan baca log (dari ujung berkas). */
    private const PINDAI_MAKS = 32 * 1048576;
    /** Potongan isi satu entri log yang dikirim ke browser. */
    private const DETAIL_MAKS = 20000;
    /** Log yang tidak boleh dikosongkan dari web: riwayat update dipakai label "asal" di daftar backup. */
    private const LOG_DIKUNCI = ['update.log'];

    // ------------------------------------------------------------------ Cek Kesehatan

    /** GET api/sistem/kesehatan */
    public function kesehatan()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $cek = [];
        foreach (['cekVersi', 'cekDatabase', 'cekSemester', 'cekBackup', 'cekDisk', 'cekFolder', 'cekStorageLink',
            'cekDataGanda', 'cekLog', 'cekPhp', 'cekPgDump', 'cekDebug'] as $fungsi) {
            try {
                $cek[] = $this->$fungsi();
            } catch (Throwable $e) {
                $cek[] = $this->hasil($fungsi, 'Pemeriksaan '.$fungsi, 'masalah', 'Gagal diperiksa', $e->getMessage());
            }
        }
        $ringkas = array_count_values(array_column($cek, 'status'));

        return response()->json([
            'cek' => $cek,
            'ringkas' => [
                'baik' => $ringkas['baik'] ?? 0,
                'peringatan' => $ringkas['peringatan'] ?? 0,
                'masalah' => $ringkas['masalah'] ?? 0,
            ],
            'waktu' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    private function cekVersi(): array
    {
        $kode = $this->bacaTeks(base_path('app_version.txt'));
        $kodeDb = $this->bacaTeks(base_path('db_version.txt'));
        $db = Setting::where('key', 'app_version')->value('value');
        $dbVersi = Setting::where('key', 'db_version')->value('value');
        $nilai = 'Aplikasi '.($kode ?: '?').' | Struktur database '.($dbVersi ?: '?');
        if ($kode && $db && version_compare($kode, $db, '!=')) {
            return $this->hasil('versi', 'Versi e-Rapor', 'peringatan', $nilai,
                "Kode aplikasi sudah versi {$kode}, tetapi database masih tercatat versi {$db}.",
                'Jalankan php artisan app:update (backup otomatis dibuat lebih dulu).');
        }
        if ($kodeDb && $dbVersi && version_compare($kodeDb, $dbVersi, '!=')) {
            return $this->hasil('versi', 'Versi e-Rapor', 'peringatan', $nilai,
                "Struktur database seharusnya versi {$kodeDb}, tercatat {$dbVersi}.",
                'Jalankan php artisan app:update.');
        }

        return $this->hasil('versi', 'Versi e-Rapor', 'baik', $nilai, 'Kode aplikasi dan database sudah sama versinya.');
    }

    private function cekDatabase(): array
    {
        try {
            $server = app(RestoreDatabase::class)->server();
            $ukuran = (int) DB::selectOne('select pg_database_size(current_database()) as ukuran')->ukuran;
        } catch (Throwable $e) {
            return $this->hasil('database', 'Database', 'masalah', 'Tidak terhubung', $e->getMessage(),
                'Periksa DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD di .env, lalu php artisan config:clear.');
        }

        return $this->hasil('database', 'Database', 'baik',
            'PostgreSQL '.$server['versi'].' | '.$server['database'].' | '.$this->ukuran($ukuran),
            'Terhubung. Ukuran database '.$this->ukuran($ukuran).'.');
    }

    private function cekSemester(): array
    {
        $aktif = Semester::where('periode_aktif', 1)->orderByDesc('semester_id')->get(['semester_id', 'nama']);
        $hariIni = now();
        $tahun = $hariIni->month >= 7 ? $hariIni->year : $hariIni->year - 1;
        $menurutTanggal = $tahun.($hariIni->month >= 7 ? '1' : '2');
        $namaTanggal = Semester::find($menurutTanggal)?->nama ?? $menurutTanggal;
        if ($aktif->isEmpty()) {
            return $this->hasil('semester', 'Periode Aktif', 'masalah', 'Belum ada',
                'Belum ada semester yang aktif, pengguna tidak bisa login.',
                'Jalankan php artisan app:update-smt, lalu atur di Pengaturan → Umum → Periode Aktif.');
        }
        $nama = $aktif->pluck('nama')->implode(', ');
        if ($aktif->count() > 1) {
            return $this->hasil('semester', 'Periode Aktif', 'peringatan', $nama,
                'Ada lebih dari satu semester yang aktif.', 'Pilih satu di Pengaturan → Umum → Periode Aktif lalu simpan.');
        }
        if ($aktif->first()->semester_id !== $menurutTanggal) {
            return $this->hasil('semester', 'Periode Aktif', 'peringatan', $nama,
                "Menurut tanggal hari ini seharusnya {$namaTanggal}. Abaikan bila memang sengaja (misalnya rapor semester lalu belum selesai).",
                'Bila perlu, ganti di Pengaturan → Umum → Periode Aktif.');
        }

        return $this->hasil('semester', 'Periode Aktif', 'baik', $nama, 'Sesuai dengan tanggal hari ini.');
    }

    private function cekBackup(): array
    {
        $daftar = app(BackupDatabase::class)->daftar();
        $total = array_sum(array_column($daftar, 'ukuran'));
        $milikSendiri = array_values(array_filter($daftar, fn ($f) => $f['asal'] !== 'Unggahan'));
        $jumlah = count($daftar).' berkas, '.$this->ukuran($total);
        if (!$milikSendiri) {
            return $this->hasil('backup', 'Backup Database', 'peringatan', 'Belum pernah | '.$jumlah,
                'Belum ada backup dari database ini.', 'Buat backup di Pengaturan → Backup/Restore Database.', 'pengaturan-backup-restore');
        }
        $terakhir = $milikSendiri[0];
        $hari = intdiv(time() - $terakhir['waktu'], 86400);
        $kapan = $hari < 1 ? 'hari ini' : $hari.' hari lalu';
        $nilai = 'Terakhir '.$kapan.' ('.date('d-m-Y H:i', $terakhir['waktu']).') | '.$jumlah;
        if ($hari >= 7) {
            return $this->hasil('backup', 'Backup Database', 'peringatan', $nilai,
                'Backup terakhir sudah '.$hari.' hari. Data yang diisi sejak itu belum ada cadangannya.',
                'Buat backup baru, lalu simpan salinannya di flashdisk / Google Drive.', 'pengaturan-backup-restore');
        }

        return $this->hasil('backup', 'Backup Database', 'baik', $nilai, 'Backup terakhir dibuat '.$kapan.'.', null, 'pengaturan-backup-restore');
    }

    private function cekDisk(): array
    {
        $bebas = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        if ($bebas === false) {
            return $this->hasil('disk', 'Ruang Disk', 'peringatan', 'Tidak terbaca', 'Server tidak mengizinkan membaca sisa ruang disk.');
        }
        $nilai = 'Sisa '.$this->ukuran($bebas).($total ? ' dari '.$this->ukuran($total) : '');
        $saran = 'Hapus berkas backup lama (setelah disalin) dan kosongkan log besar di tab Log.';
        if ($bebas < 500 * 1048576) {
            return $this->hasil('disk', 'Ruang Disk', 'masalah', $nilai, 'Ruang disk hampir habis: backup, unggah, dan restore bisa gagal.', $saran);
        }
        if ($bebas < 2 * 1073741824) {
            return $this->hasil('disk', 'Ruang Disk', 'peringatan', $nilai, 'Ruang disk mulai sempit.', $saran);
        }

        return $this->hasil('disk', 'Ruang Disk', 'baik', $nilai, 'Cukup.');
    }

    private function cekFolder(): array
    {
        $folder = [
            'storage/app' => storage_path('app'),
            'storage/framework/cache' => storage_path('framework/cache'),
            'storage/framework/sessions' => storage_path('framework/sessions'),
            'storage/framework/views' => storage_path('framework/views'),
            'storage/logs' => storage_path('logs'),
            'bootstrap/cache' => base_path('bootstrap/cache'),
        ];
        $gagal = [];
        foreach ($folder as $nama => $path) {
            if (!is_dir($path) || !is_writable($path)) {
                $gagal[] = $nama;
            }
        }
        if ($gagal) {
            $saran = PHP_OS_FAMILY === 'Windows'
                ? 'Pastikan folder ada dan tidak read-only.'
                : 'Di server: chown -R www:www storage bootstrap/cache (sesuaikan user web server).';

            return $this->hasil('folder', 'Folder Tulis', 'masalah', implode(', ', $gagal),
                'Folder ini tidak ada atau tidak bisa ditulis: unggah, backup, log, dan cache bisa gagal.', $saran);
        }

        return $this->hasil('folder', 'Folder Tulis', 'baik', 'Semua bisa ditulis', 'storage dan bootstrap/cache bisa ditulis.');
    }

    private function cekStorageLink(): array
    {
        $link = public_path('storage');
        if (!file_exists($link)) {
            return $this->hasil('storage', 'Link Storage', 'peringatan', 'Belum ada',
                'public/storage belum dibuat: foto, logo, dan tanda tangan tidak tampil.', 'Jalankan php artisan storage:link');
        }
        $tujuan = realpath($link);
        if ($tujuan && realpath(storage_path('app/public')) !== $tujuan) {
            return $this->hasil('storage', 'Link Storage', 'peringatan', 'Menunjuk ke folder lain',
                'public/storage menunjuk ke '.$tujuan.'.', 'Hapus public/storage, lalu jalankan php artisan storage:link');
        }

        return $this->hasil('storage', 'Link Storage', 'baik', 'Ada', 'Foto dan berkas unggahan bisa tampil.');
    }

    private function cekLog(): array
    {
        $berkas = $this->daftarLog();
        $total = array_sum(array_column($berkas, 'ukuran'));
        $nilai = count($berkas).' berkas, '.$this->ukuran($total);
        if ($total > 200 * 1048576) {
            return $this->hasil('log', 'Berkas Log', 'peringatan', $nilai, 'Berkas log sudah besar dan memakan ruang disk.',
                'Buka tab Log, unduh bila perlu, lalu kosongkan.', 'log');
        }

        return $this->hasil('log', 'Berkas Log', 'baik', $nilai, 'Ukuran wajar.', null, 'log');
    }

    private function cekPhp(): array
    {
        $wajib = ['pdo_pgsql', 'zip', 'gd', 'mbstring', 'fileinfo', 'openssl', 'curl'];
        $kurang = array_values(array_filter($wajib, fn ($e) => !extension_loaded($e)));
        $memori = ini_get('memory_limit');
        $nilai = 'PHP '.PHP_VERSION.' | memory_limit '.$memori.' | unggah '.ini_get('upload_max_filesize');
        if ($kurang) {
            return $this->hasil('php', 'PHP', 'masalah', $nilai, 'Ekstensi PHP belum aktif: '.implode(', ', $kurang).'.',
                'Aktifkan di php.ini (extension=...) lalu restart web server.');
        }
        $byte = $this->byte($memori);
        if ($byte > 0 && $byte < 256 * 1048576) {
            return $this->hasil('php', 'PHP', 'peringatan', $nilai, 'memory_limit kecil: cetak rapor/leger dan unduh Excel bisa gagal.',
                'Naikkan memory_limit di php.ini menjadi 512M atau lebih.');
        }

        return $this->hasil('php', 'PHP', 'baik', $nilai, 'Ekstensi yang dibutuhkan sudah aktif.');
    }

    private function cekPgDump(): array
    {
        if (!function_exists('proc_open')) {
            return $this->hasil('pgdump', 'Alat Backup', 'baik', 'Backup PHP',
                'Server mematikan proc_open, jadi backup memakai jalur PHP (hasilnya sama, sedikit lebih lambat).');
        }
        $folder = config('database.connections.'.config('database.default').'.dump.dump_binary_path');
        $exe = PHP_OS_FAMILY === 'Windows' ? 'pg_dump.exe' : 'pg_dump';
        if ($folder && is_file(rtrim($folder, '\\/').DIRECTORY_SEPARATOR.$exe)) {
            return $this->hasil('pgdump', 'Alat Backup', 'baik', 'pg_dump', 'Ditemukan di '.$folder.'.');
        }

        return $this->hasil('pgdump', 'Alat Backup', 'baik', 'pg_dump dari PATH / backup PHP',
            'Folder pg_dump tidak ditemukan; backup mencoba pg_dump di PATH, dan bila gagal otomatis memakai backup PHP.');
    }

    private function cekDebug(): array
    {
        $debug = (bool) config('app.debug');
        $host = request()->getHost();
        $lokal = $host === 'localhost' || str_ends_with($host, '.test')
            || filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        $nilai = 'APP_ENV '.config('app.env').' | APP_DEBUG '.($debug ? 'true' : 'false').' | '.config('app.timezone').' '.now()->format('H:i');
        if ($debug && !$lokal) {
            return $this->hasil('debug', 'Mode Debug', 'peringatan', $nilai,
                'e-Rapor dibuka lewat internet dengan APP_DEBUG=true: pesan galat bisa menampilkan detail server ke siapa saja.',
                'Ubah APP_DEBUG=false di .env, lalu php artisan config:clear (atau config:cache bila dipakai).');
        }

        return $this->hasil('debug', 'Mode Debug', 'baik', $nilai, $debug ? 'Debug aktif, wajar untuk jaringan lokal sekolah.' : 'Debug mati.');
    }

    private function cekDataGanda(): array
    {
        $semester_id = $this->semesterId();
        $kelompok = CekDataGanda::jalankan($semester_id);
        $isi = array_filter($kelompok, fn ($k) => count($k['baris']));
        if (!$isi) {
            return $this->hasil('ganda', 'Data Ganda', 'baik', 'Tidak ada', 'Tidak ada rombel, siswa, mapel, atau ekskul yang dobel di semester ini.');
        }
        $jumlah = array_sum(array_map(fn ($k) => count($k['baris']), $isi));
        $rincian = implode(', ', array_map(fn ($k) => $k['judul'].' ('.count($k['baris']).')', $isi));

        return $this->hasil('ganda', 'Data Ganda', 'peringatan', $jumlah.' temuan', $rincian.'.',
            'Lihat tab Data Ganda, rapikan di Dapodik / e-Rapor, lalu sinkron ulang.', 'ganda');
    }

    // ------------------------------------------------------------------ Data Ganda

    /** GET api/sistem/data-ganda — rincian data dobel semester ini (hanya membaca). */
    public function data_ganda()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        $semester_id = $this->semesterId();

        return response()->json([
            'semester' => Semester::find($semester_id)?->nama ?? $semester_id,
            'kelompok' => CekDataGanda::jalankan($semester_id),
        ]);
    }

    private function semesterId(): string
    {
        return (string) (Semester::find(request()->semester_id)?->semester_id
            ?? Semester::where('periode_aktif', 1)->orderByDesc('semester_id')->value('semester_id'));
    }

    // ------------------------------------------------------------------ Log

    /** GET api/sistem/log — daftar berkas log. */
    public function log()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }

        return response()->json(['berkas' => $this->daftarLog()]);
    }

    /**
     * GET api/sistem/log/baca?berkas=laravel.log&jumlah=100&level=error&cari=...&sebelum=<byte>
     * Entri terbaru lebih dulu. "sebelum" = posisi byte dari jawaban sebelumnya (tombol "Muat lebih lama").
     */
    public function baca_log()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        if (!$path = $this->berkasLog(request()->berkas)) {
            return response()->json(['message' => 'Berkas log tidak ditemukan.'], 404);
        }
        $jumlah = min(500, max(10, (int) (request()->jumlah ?: 100)));
        $level = in_array(request()->level, ['error', 'warning'], true) ? request()->level : null;
        $cari = trim((string) request()->cari);
        $ukuran = filesize($path);
        $akhir = request()->filled('sebelum') ? min($ukuran, max(0, (int) request()->sebelum)) : $ukuran;

        $entri = [];
        $posisi = $akhir;
        $dipindai = 0;
        $fh = fopen($path, 'rb');
        try {
            $sisa = '';      // potongan baris paling awal yang belum lengkap
            $tumpuk = [];    // baris entri yang sedang dikumpulkan (urutan terbalik)
            $awalTumpuk = $akhir;
            while ($posisi > 0 && count($entri) < $jumlah && $dipindai < self::PINDAI_MAKS) {
                $baca = min(65536, $posisi);
                $posisi -= $baca;
                $dipindai += $baca;
                fseek($fh, $posisi);
                $blok = fread($fh, $baca).$sisa;
                $baris = explode("\n", $blok);
                // baris pertama mungkin terpotong, kecuali sudah di awal berkas
                $sisa = $posisi > 0 ? array_shift($baris) : '';
                $offset = $posisi + strlen($sisa) + ($posisi > 0 ? 1 : 0);
                $panjang = array_map(fn ($b) => strlen($b) + 1, $baris);
                $mulaiBaris = [];
                foreach ($panjang as $i => $p) {
                    $mulaiBaris[$i] = $offset;
                    $offset += $p;
                }
                for ($i = count($baris) - 1; $i >= 0; $i--) {
                    $tumpuk[] = rtrim($baris[$i], "\r");
                    if ($this->awalEntri($baris[$i])) {
                        $this->simpanEntri($entri, array_reverse($tumpuk), $mulaiBaris[$i], $level, $cari);
                        $tumpuk = [];
                        $awalTumpuk = $mulaiBaris[$i];
                        if (count($entri) >= $jumlah) {
                            break;
                        }
                    }
                }
            }
            if ($posisi === 0 && count($entri) < $jumlah) {
                if ($sisa !== '') {
                    $tumpuk[] = $sisa;
                }
                if (array_filter($tumpuk, fn ($b) => trim($b) !== '')) {
                    $this->simpanEntri($entri, array_reverse($tumpuk), 0, $level, $cari);
                }
                $awalTumpuk = 0;
            }
        } finally {
            fclose($fh);
        }
        // Lanjutan dimulai dari entri utuh terakhir yang sudah diproses.
        $lanjut = count($entri) >= $jumlah ? end($entri)['posisi'] : $awalTumpuk;
        if ($lanjut >= $akhir && $posisi > 0) {
            $lanjut = $posisi; // satu entri raksasa (> batas pindai): lompati supaya "Muat lebih lama" tetap maju
        }

        return response()->json([
            'berkas' => basename($path),
            'ukuran' => $ukuran,
            'entri' => $entri,
            'sebelum' => $lanjut,
            'masih_ada' => $lanjut > 0,
            'dipindai' => $dipindai,
            'batas_pindai' => $dipindai >= self::PINDAI_MAKS && count($entri) < $jumlah,
        ]);
    }

    /** GET api/sistem/log/unduh?berkas=... — berkas utuh (dikirim bertahap dari disk). */
    public function unduh_log()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        if (!$path = $this->berkasLog(request()->berkas)) {
            return response()->json(['message' => 'Berkas log tidak ditemukan.'], 404);
        }

        return response()->download($path, basename($path), ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** POST api/sistem/log/kosongkan {berkas} */
    public function kosongkan_log()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }
        if (!$path = $this->berkasLog(request()->berkas)) {
            return response()->json(['message' => 'Berkas log tidak ditemukan.'], 404);
        }
        $nama = basename($path);
        if (in_array($nama, self::LOG_DIKUNCI, true)) {
            return response()->json(['message' => $nama.' berisi riwayat update/restore dan dipakai daftar backup, jadi tidak bisa dikosongkan dari sini.'], 422);
        }
        $ukuran = filesize($path);
        $fh = @fopen($path, 'r+');
        if (!$fh || !ftruncate($fh, 0)) {
            $fh && fclose($fh);

            return response()->json(['message' => 'Berkas '.$nama.' tidak bisa dikosongkan (sedang dipakai atau tidak ada izin tulis).'], 500);
        }
        fclose($fh);
        clearstatcache(true, $path);
        Log::info('Berkas log dikosongkan dari Pengaturan → Kesehatan & Log', [
            'berkas' => $nama, 'ukuran_sebelum' => $ukuran, 'admin' => request()->user()?->email,
        ]);

        return response()->json(['message' => $nama.' dikosongkan ('.$this->ukuran($ukuran).' dibebaskan).']);
    }

    // ------------------------------------------------------------------ Bantuan

    /** Satu baris adalah awal entri log bila diawali "[YYYY-MM-DD HH:MM:SS". */
    private function awalEntri(string $baris): bool
    {
        return (bool) preg_match('/^\[\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}/', $baris);
    }

    private function simpanEntri(array &$entri, array $baris, int $posisi, ?string $level, string $cari): void
    {
        $kepala = $baris[0] ?? '';
        $waktu = null;
        $tingkat = null;
        $pesan = $kepala;
        // Laravel: [2026-12-14 08:54:42] local.ERROR: pesan {"konteks"}
        if (preg_match('/^\[([^\]]+)\]\s+(?:[\w-]+\.)?([A-Z]+):\s?(.*)$/s', $kepala, $m)) {
            [$waktu, $tingkat, $pesan] = [$m[1], strtolower($m[2]), $m[3]];
        } elseif (preg_match('/^\[([^\]]+)\]\s*(.*)$/s', $kepala, $m)) {
            // update.log: [waktu] STATUS | ...
            [$waktu, $pesan] = [$m[1], $m[2]];
            $tingkat = preg_match('/^(GAGAL|DIBATALKAN|ROLLBACK)/', $pesan) ? 'error' : 'info';
        }
        if ($level === 'error' && !in_array($tingkat, ['error', 'critical', 'alert', 'emergency'], true)) {
            return;
        }
        if ($level === 'warning' && !in_array($tingkat, ['warning', 'error', 'critical', 'alert', 'emergency'], true)) {
            return;
        }
        $detail = rtrim(implode("\n", array_slice($baris, 1)));
        if ($cari !== '' && stripos($kepala, $cari) === false && stripos($detail, $cari) === false) {
            return;
        }
        $terpotong = strlen($detail) > self::DETAIL_MAKS;
        $entri[] = [
            'posisi' => $posisi,
            'waktu' => $waktu,
            'level' => $tingkat,
            'pesan' => mb_strcut($pesan, 0, 2000, 'UTF-8'),
            'detail' => $terpotong ? mb_strcut($detail, 0, self::DETAIL_MAKS, 'UTF-8') : $detail,
            'terpotong' => $terpotong,
            'jumlah_baris' => count($baris),
        ];
    }

    /** @return array<int, array{nama: string, ukuran: int, waktu: string, dikunci: bool}> terbaru di atas */
    private function daftarLog(): array
    {
        $daftar = [];
        foreach (glob(storage_path('logs').DIRECTORY_SEPARATOR.'*.log') ?: [] as $f) {
            $daftar[] = [
                'nama' => basename($f),
                'ukuran' => filesize($f),
                'waktu' => date('Y-m-d H:i:s', filemtime($f)),
                'dikunci' => in_array(basename($f), self::LOG_DIKUNCI, true),
            ];
        }
        usort($daftar, fn ($a, $b) => strcmp($b['waktu'], $a['waktu']));

        return $daftar;
    }

    /** Path berkas log yang sah (hanya nama *.log langsung di storage/logs), atau null. */
    private function berkasLog(?string $nama): ?string
    {
        $nama = basename((string) $nama);
        if (!preg_match('/^[\w.\-]+\.log$/', $nama)) {
            return null;
        }
        $path = storage_path('logs').DIRECTORY_SEPARATOR.$nama;

        return is_file($path) ? $path : null;
    }

    /** Sama dengan pengaman backup di SettingController: hanya Administrator semester aktif / yang dipilih. */
    private function bukanAdmin()
    {
        $semester = Semester::find(request()->semester_id) ?? Semester::where('periode_aktif', 1)->first();
        if (!$semester || !request()->user()?->hasRole('admin', $semester->nama)) {
            return response()->json(['message' => 'Hanya Administrator yang boleh membuka halaman ini.'], 403);
        }

        return null;
    }

    private function hasil(string $kunci, string $judul, string $status, string $nilai, string $keterangan, ?string $saran = null, ?string $tautan = null): array
    {
        return compact('kunci', 'judul', 'status', 'nilai', 'keterangan', 'saran', 'tautan');
    }

    private function bacaTeks(string $path): ?string
    {
        return is_file($path) ? trim((string) File::get($path)) : null;
    }

    private function ukuran(float|int $byte): string
    {
        $satuan = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($byte >= 1024 && $i < count($satuan) - 1) {
            $byte /= 1024;
            $i++;
        }

        return ($i ? number_format($byte, 1, ',', '.') : $byte).' '.$satuan[$i];
    }

    private function byte(string $nilai): int
    {
        $nilai = trim($nilai);
        if ($nilai === '' || $nilai === '-1') {
            return -1;
        }
        $angka = (int) $nilai;

        return match (strtolower(substr($nilai, -1))) {
            'g' => $angka * 1073741824,
            'm' => $angka * 1048576,
            'k' => $angka * 1024,
            default => $angka,
        };
    }
}
