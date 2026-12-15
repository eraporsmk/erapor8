<?php

namespace App\Http\Controllers;

use App\Models\MatevRapor;
use App\Models\Pembelajaran;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Sinkronisasi → Kirim Nilai ke Dapodik (versi baru). Endpoint lama di SinkronisasiController (cek-koneksi,
 * rombongan-belajar, matev-rapor, kirim-nilai) TIDAK diubah dan tetap dipakai halaman lama.
 *
 * Bedanya dengan cara lama:
 * - Cek koneksi tidak mengosongkan isian; galat Dapodik (mis. "IP Address ... berbeda") ditampilkan apa adanya
 *   beserta saran dan IP server e-Rapor yang terlihat dari jaringan.
 * - Pengiriman per MATA PELAJARAN (satu request per mapel), sehingga halaman bisa menampilkan progres dan tidak
 *   kena batas waktu PHP-FPM saat satu kelas berisi ratusan nilai.
 * - Setiap nilai yang berhasil dikirim dicatat di dapodik_kirim_nilai. Dibandingkan dengan nilai_akhir sekarang
 *   → nilai "baru" (belum pernah dikirim) dan "berubah" (beda dengan yang dikirim) terlihat, tombol jadi Kirim Ulang,
 *   dan Kirim Ulang hanya mengirim yang baru/berubah.
 * - Deskripsi capaian kompetensi ikut dikirim sebagai ket_kognitif (diringkas ≤ 300 karakter, batas kolom Dapodik).
 *   Bila Dapodik menolaknya, nilai dikirim ulang tanpa deskripsi sehingga nilai tetap masuk. Admin bisa mematikan
 *   pengiriman deskripsi (CP) per rombel atau untuk semua rombel (tabel dapodik_kirim_opsi; bawaan: dikirim).
 * Selebihnya isi data yang dikirim ke Dapodik (postMatevRapor & postNilai) sama persis dengan cara lama.
 *
 * SQL dijaga kompatibel PostgreSQL lama: tanpa FILTER, LATERAL, jsonb, ON CONFLICT.
 */
class KirimNilaiDapodikController extends Controller
{
    /** Lama maksimal satu panggilan kirim mengirim nilai; aman di bawah request_terminate_timeout 60 dtk. */
    protected int $batasDetik = 40;

    /**
     * Jumlah nilai yang dikirim bersamaan ke Dapodik: mulai dari $paralel, lalu ADAPTIF — dicoba naik 2, dan hanya
     * dipertahankan bila nilai yang masuk per detik benar-benar bertambah (Dapodik asli sering memproses berurutan:
     * menambah kiriman bersamaan hanya membuatnya lebih lambat menjawab, tidak lebih cepat). Turun bila Dapodik menolak
     * karena sibuk atau mendadak jauh lebih lambat. Tidak pernah melebihi $paralelMaks supaya server Dapodik sekolah
     * tidak terbebani. Nilai terakhir dikembalikan ke halaman untuk panggilan berikutnya.
     */
    protected int $paralel = 5;

    protected int $paralelMin = 2;

    protected int $paralelMaks = 12;

    /** GET api/kirim-nilai-dapodik — pengaturan koneksi tersimpan + ringkasan kiriman per rombel. */
    public function index()
    {
        if ($tolak = $this->tidakBerhak()) {
            return $tolak;
        }
        $this->matikanMemoize();
        $semester = $this->semester();
        $sekolahId = request()->user()->sekolah_id;

        $mapel = collect($this->ringkasanMapel($sekolahId, $semester->semester_id))->groupBy('rombongan_belajar_id');
        $opsi = $this->adaTabelOpsi()
            ? DB::table('dapodik_kirim_opsi')->where('sekolah_id', $sekolahId)->pluck('kirim_deskripsi', 'rombongan_belajar_id')
            : collect();
        $rombel = RombonganBelajar::where('sekolah_id', $sekolahId)
            ->where('semester_id', $semester->semester_id)
            ->whereIn('jenis_rombel', [1, 16])
            ->with(['wali_kelas' => fn ($q) => $q->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang')])
            ->orderBy('tingkat')->orderBy('nama')
            ->get(['rombongan_belajar_id', 'nama', 'tingkat', 'guru_id'])
            ->map(function ($r) use ($mapel, $opsi) {
                $baris = $mapel->get($r->rombongan_belajar_id, collect());
                $total = (int) $baris->sum('nilai_total');
                $sama = (int) $baris->sum('sama');
                $berubah = (int) $baris->sum('berubah');
                $kirimDeskripsi = (bool) ($opsi[$r->rombongan_belajar_id] ?? true);
                // CP dimatikan → perubahan deskripsi tidak dihitung (diterapkan di sini, bukan lewat JOIN di SQL).
                $deskripsi = $kirimDeskripsi ? (int) $baris->sum('deskripsi_berubah') : 0;
                $data = [
                    'rombongan_belajar_id' => $r->rombongan_belajar_id,
                    'nama' => $r->nama,
                    'tingkat' => (int) $r->tingkat,
                    'wali_kelas' => $r->wali_kelas?->nama_lengkap ?? '-',
                    'mapel' => $baris->count(),
                    'matev' => $baris->whereNotNull('id_evaluasi')->count(),
                    'matev_terkirim' => $baris->where('matev_status', 1)->count(),
                    // Mapel bernilai yang belum punya mata evaluasi → halaman membuatnya dulu sebelum mengirim.
                    'matev_kurang' => $baris->filter(fn ($m) => $m->nilai_total > 0 && !$m->id_evaluasi)->count(),
                    'mapel_tanpa_nilai' => $baris->filter(fn ($m) => (int) $m->nilai_total === 0)->count(),
                    'nilai_total' => $total,
                    'nilai_terkirim' => $sama,
                    'nilai_berubah' => $berubah,
                    'nilai_baru' => $total - $sama - $berubah,
                    // Nilai sama dengan yang terkirim, tetapi deskripsinya baru / berubah (termasuk yang dulu
                    // dikirim tanpa deskripsi).
                    'deskripsi_berubah' => $deskripsi,
                    'kirim_deskripsi' => $kirimDeskripsi,
                    'terakhir' => $this->waktu($baris->max('terakhir')),
                ];
                $data['status'] = $this->statusRombel($data);

                return $data;
            })->values();

        $hitung = fn ($status) => $rombel->where('status', $status)->count();

        return response()->json([
            'semester' => $semester->nama,
            'semester_id' => $semester->semester_id,
            'koneksi' => [
                'url_dapodik' => get_setting('url_dapodik', $sekolahId),
                'token_dapodik' => get_setting('token_dapodik', $sekolahId),
            ],
            'rombel' => $rombel,
            'ringkasan' => [
                'rombel' => $rombel->count(),
                'terkirim' => $hitung('terkirim'),
                'berubah' => $hitung('berubah') + $hitung('lama'),
                'belum' => $hitung('belum'),
                'nilai_total' => $rombel->sum('nilai_total'),
                'nilai_terkirim' => $rombel->sum('nilai_terkirim'),
                'kirim_deskripsi' => $rombel->where('kirim_deskripsi', true)->count(),
            ],
        ]);
    }

    /**
     * POST api/kirim-nilai-dapodik/cek-koneksi — uji URL & token ke Web Service Dapodik (getSekolah).
     * simpan=1 (bawaan): bila berhasil, URL & token disimpan (kunci setelan sama dengan cara lama). Galat selalu
     * dibalas HTTP 200 dengan ok=false supaya isian di halaman tidak hilang.
     */
    public function cekKoneksi()
    {
        if ($tolak = $this->tidakBerhak()) {
            return $tolak;
        }
        $url = $this->rapikanUrl((string) request()->input('url_dapodik'));
        $token = trim((string) request()->input('token_dapodik'));
        $galatIsian = [];
        if ($url === '') {
            $galatIsian['url_dapodik'] = 'URL Dapodik wajib diisi, contoh: http://localhost:5774';
        } elseif (!filter_var($url, FILTER_VALIDATE_URL)) {
            $galatIsian['url_dapodik'] = 'Format URL tidak valid, contoh: http://192.168.1.10:5774';
        }
        if ($token === '') {
            $galatIsian['token_dapodik'] = 'Token wajib diisi. Salin dari Dapodik → Pengaturan → Web Service.';
        }
        if ($galatIsian) {
            return response()->json(['ok' => false, 'galat_isian' => $galatIsian, 'judul' => 'Isian belum lengkap',
                'pesan' => 'Periksa kembali isian yang ditandai merah.', 'url_dapodik' => $url]);
        }

        $sekolah = request()->user()->sekolah;
        $semester = $this->semester();
        $urlTes = $url.'/WebService/getSekolah?npsn='.$sekolah->npsn.'&semester_id='.$semester->semester_id;
        $hasil = [
            'ok' => false,
            'url_dapodik' => $url,
            'ip_server' => $this->ipKeluar($url),
            'detail' => ['url_tes' => $urlTes, 'status_http' => null, 'cuplikan' => null],
        ];

        try {
            $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(20)->get($urlTes);
        } catch (ConnectionException $e) {
            return response()->json($hasil + [
                'judul' => 'Dapodik tidak bisa dihubungi',
                'pesan' => 'Server e-Rapor tidak mendapat jawaban dari '.$url.'.',
                'saran' => $this->saran('koneksi', $url),
                'teknis' => $e->getMessage(),
            ]);
        } catch (\Throwable $e) {
            return response()->json($hasil + [
                'judul' => 'Gagal menghubungi Dapodik',
                'pesan' => $e->getMessage(),
                'saran' => $this->saran('koneksi', $url),
            ]);
        }

        $hasil['detail']['status_http'] = $response->status();
        $hasil['detail']['cuplikan'] = Str::limit(trim(strip_tags($response->body())), 400);
        $body = $this->bacaJson($response);
        $pesanDapodik = $this->pesanDapodik($response, $body);
        $berhasil = $response->successful() && $body && !(isset($body->success) && $body->success === false);

        if (!$berhasil) {
            return response()->json($hasil + [
                'judul' => 'Dapodik menolak permintaan',
                'pesan' => $pesanDapodik ?: 'Jawaban Dapodik tidak dikenali (HTTP '.$response->status().').',
                'saran' => $this->saran($pesanDapodik ?: 'http'.$response->status(), $url),
            ]);
        }

        if (request()->boolean('simpan', true)) {
            foreach (['url_dapodik' => $url, 'token_dapodik' => $token] as $kunci => $nilai) {
                Setting::updateOrCreate(['key' => $kunci, 'sekolah_id' => $sekolah->sekolah_id], ['value' => $nilai]);
            }
        }
        $rows = $body->rows ?? null;
        $dataSekolah = is_array($rows) ? ($rows[0] ?? null) : $rows;

        return response()->json(array_merge($hasil, [
            'ok' => true,
            'judul' => 'Terhubung ke Dapodik',
            'pesan' => 'Koneksi Web Service Dapodik berhasil'.(request()->boolean('simpan', true) ? ' dan pengaturan disimpan.' : '.'),
            'sekolah' => [
                'nama' => $dataSekolah->nama ?? $sekolah->nama,
                'npsn' => $dataSekolah->npsn ?? $sekolah->npsn,
            ],
        ]));
    }

    /**
     * GET api/kirim-nilai-dapodik/data-dapodik — daftar id rombel & pembelajaran yang ADA di Dapodik (getRombonganBelajar).
     * Dipanggil sekali di awal pengiriman: rombel/pembelajaran yang tidak ada di Dapodik (mis. sudah dihapus di sana)
     * dilewati dengan keterangan, bukan dikirim lalu ditolak. Bila Dapodik tidak bisa ditanya, ok=false dan halaman
     * tetap mengirim seperti biasa (tanpa pengecekan ini).
     */
    public function dataDapodik()
    {
        if ($tolak = $this->tidakBerhak()) {
            return $tolak;
        }
        $user = request()->user();
        $semester = $this->semester();
        $url = get_setting('url_dapodik', $user->sekolah_id);
        $token = get_setting('token_dapodik', $user->sekolah_id);
        if (!$url || !$token) {
            return response()->json(['ok' => false, 'pesan' => 'Pengaturan koneksi Dapodik belum disimpan.']);
        }
        try {
            $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(60)
                ->get($url.'/WebService/getRombonganBelajar?npsn='.$user->sekolah->npsn.'&semester_id='.$semester->semester_id);
        } catch (ConnectionException $e) {
            return response()->json(['ok' => false, 'pesan' => 'Dapodik tidak bisa dihubungi untuk mengambil daftar rombel.']);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'pesan' => 'Daftar rombel Dapodik tidak bisa diambil: '.$e->getMessage()]);
        }
        $body = $this->bacaJson($response);
        if (!$response->successful() || !is_array($body->rows ?? null)) {
            return response()->json(['ok' => false, 'pesan' => 'Daftar rombel Dapodik tidak bisa dibaca: '
                .($this->pesanDapodik($response, $body) ?: 'HTTP '.$response->status())]);
        }
        $rombel = [];
        $pembelajaran = [];
        foreach ($body->rows as $r) {
            $rombel[] = $r->rombongan_belajar_id ?? null;
            foreach ($r->pembelajaran ?? [] as $p) {
                $pembelajaran[] = $p->pembelajaran_id ?? null;
            }
        }

        return response()->json([
            'ok' => true,
            'rombel' => array_values(array_filter($rombel)),
            'pembelajaran' => array_values(array_filter($pembelajaran)),
        ]);
    }

    /** GET api/kirim-nilai-dapodik/rombel?rombongan_belajar_id= — rincian per mapel + daftar siswa yang baru/berubah. */
    public function rombel()
    {
        if ($tolak = $this->tidakBerhak()) {
            return $tolak;
        }
        $this->matikanMemoize();
        $semester = $this->semester();
        $sekolahId = request()->user()->sekolah_id;
        $rombelId = (string) request()->input('rombongan_belajar_id');
        $rombel = RombonganBelajar::where('sekolah_id', $sekolahId)->findOrFail($rombelId, ['rombongan_belajar_id', 'nama']);

        $mapel = collect($this->ringkasanMapel($sekolahId, $semester->semester_id, $rombelId));
        $kirimDeskripsi = $this->kirimDeskripsi($rombelId);
        $bedaDeskripsi = $kirimDeskripsi ? ' OR '.$this->sqlDeskripsiBeda() : '';
        $siswa = collect(DB::select("
            SELECT n.pembelajaran_id, n.nilai, l.nilai AS nilai_kirim, n.desk_p, n.desk_k, pd.nama, pd.nisn
            FROM ({$this->sqlNilai()}) n
            JOIN pembelajaran p ON p.pembelajaran_id = n.pembelajaran_id
            JOIN anggota_rombel ar ON ar.anggota_rombel_id = n.anggota_rombel_id
            JOIN peserta_didik pd ON pd.peserta_didik_id = ar.peserta_didik_id
            LEFT JOIN ({$this->sqlMatev()}) m ON m.pembelajaran_id = n.pembelajaran_id
            LEFT JOIN dapodik_kirim_nilai l ON l.id_evaluasi = m.id_evaluasi AND l.anggota_rombel_id = n.anggota_rombel_id
            WHERE p.rombongan_belajar_id = ? AND (l.nilai IS NULL OR l.nilai <> n.nilai{$bedaDeskripsi})
            ORDER BY pd.nama
        ", [$sekolahId, $semester->semester_id, $rombelId]))->groupBy('pembelajaran_id');

        return response()->json([
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'nama' => $rombel->nama,
            'kirim_deskripsi' => $kirimDeskripsi,
            'mapel' => $mapel->map(function ($m) use ($siswa, $kirimDeskripsi) {
                $daftar = $siswa->get($m->pembelajaran_id, collect());
                $total = (int) $m->nilai_total;
                $sama = (int) $m->sama;
                $berubah = (int) $m->berubah;

                return [
                    'pembelajaran_id' => $m->pembelajaran_id,
                    'nama' => $m->nama_mapel,
                    'guru' => $m->guru ?? '-',
                    'no_urut' => (int) $m->no_urut,
                    'id_evaluasi' => $m->id_evaluasi,
                    'nm_mata_evaluasi' => $m->nm_mata_evaluasi,
                    'matev_status' => (int) $m->matev_status,
                    'nilai_total' => $total,
                    'nilai_terkirim' => $sama,
                    'nilai_berubah' => $berubah,
                    'nilai_baru' => $total - $sama - $berubah,
                    'deskripsi_berubah' => $kirimDeskripsi ? (int) $m->deskripsi_berubah : 0,
                    'terakhir' => $this->waktu($m->terakhir),
                    'berubah' => $daftar->filter(fn ($s) => $s->nilai_kirim !== null && (int) $s->nilai_kirim !== (int) $s->nilai)
                        ->map(fn ($s) => [
                            'nama' => $s->nama, 'nisn' => $s->nisn, 'lama' => (int) $s->nilai_kirim, 'baru' => (int) $s->nilai,
                        ])->values(),
                    // Nilainya sama, deskripsinya baru/berubah: tampilkan deskripsi yang akan dikirim.
                    'deskripsi' => $daftar->filter(fn ($s) => $s->nilai_kirim !== null && (int) $s->nilai_kirim === (int) $s->nilai)
                        ->map(fn ($s) => [
                            'nama' => $s->nama, 'nisn' => $s->nisn, 'deskripsi' => $this->ringkasDeskripsi($s->desk_p, $s->desk_k),
                        ])->values(),
                    // Nama siswa bernilai baru hanya berguna bila mapel ini sudah pernah dikirim sebagian.
                    'baru' => $sama + $berubah > 0 ? $daftar->whereNull('nilai_kirim')->map(fn ($s) => [
                        'nama' => $s->nama, 'nisn' => $s->nisn, 'baru' => (int) $s->nilai,
                    ])->values() : [],
                ];
            })->values(),
        ]);
    }

    /**
     * POST api/kirim-nilai-dapodik/kirim — kirim SATU mapel (mata evaluasi + nilainya) ke Dapodik.
     * semua=1: semua nilai dikirim ulang; bawaan: hanya nilai yang baru / berubah sejak terakhir dikirim.
     */
    public function kirim()
    {
        if ($tolak = $this->tidakBerhak()) {
            return $tolak;
        }
        $this->matikanMemoize();
        $user = request()->user();
        $sekolahId = $user->sekolah_id;
        $semester = $this->semester();
        $url = get_setting('url_dapodik', $sekolahId);
        $token = get_setting('token_dapodik', $sekolahId);
        if (!$url || !$token) {
            return response()->json(['message' => 'Pengaturan koneksi Dapodik belum disimpan. Isi URL & token lalu Tes Koneksi.'], 422);
        }
        $pembelajaran = Pembelajaran::where('sekolah_id', $sekolahId)
            ->where('semester_id', $semester->semester_id)
            ->findOrFail((string) request()->input('pembelajaran_id'));
        // Mapel tanpa nilai (mis. agama yang tidak punya siswa) tidak dikirim: mata evaluasi kosong tidak berguna,
        // dan pembelajaran semacam ini sering sudah dihapus di Dapodik sehingga ditolak (foreign key).
        $adaNilai = DB::selectOne("SELECT COUNT(*) AS n FROM ({$this->sqlNilai()}) n WHERE n.pembelajaran_id = ?",
            [$sekolahId, $semester->semester_id, $pembelajaran->pembelajaran_id])->n;
        if (!$adaNilai) {
            return response()->json(['ok' => true, 'mapel' => $pembelajaran->nama_mata_pelajaran, 'dikirim' => 0, 'gagal' => 0,
                'sisa' => 0, 'lewati' => 0, 'dilewati' => 0, 'tanpa_nilai' => true, 'pesan' => null, 'saran' => null]);
        }

        $matev = DB::selectOne("SELECT * FROM ({$this->sqlMatev()}) m WHERE m.pembelajaran_id = ?", [$pembelajaran->pembelajaran_id]);
        if (!$matev) {
            return response()->json(['message' => 'Mata evaluasi '.$pembelajaran->nama_mata_pelajaran.' belum dibuat. Klik Kirim pada kelasnya untuk membuatnya otomatis.'], 422);
        }
        // Lewat model (bukan DB::table) supaya format tanggal di JSON sama persis dengan cara lama ($matev->toArray()).
        $matev = MatevRapor::findOrFail($matev->id_evaluasi)->toArray();

        $npsn = $user->sekolah->npsn;
        $query = '?npsn='.$npsn.'&semester_id='.$semester->semester_id;
        $updaterId = Cache::remember('dapodik_updater_'.$sekolahId.'_'.$semester->semester_id.'_'.$user->email, 600,
            fn () => getUpdaterID($sekolahId, $npsn, $semester->semester_id, $user->email));
        $http = fn () => Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(30);

        // Nilai yang akan dikirim (diambil dulu supaya request ke Dapodik bisa dilewati bila tidak ada).
        $nilai = collect(DB::select("
            SELECT n.nilai_akhir_id, n.anggota_rombel_id, n.nilai, n.desk_p, n.desk_k, n.desk_md5,
                l.nilai AS nilai_kirim, CASE WHEN {$this->sqlDeskripsiBeda()} THEN 1 ELSE 0 END AS desk_beda
            FROM ({$this->sqlNilai()}) n
            LEFT JOIN dapodik_kirim_nilai l ON l.id_evaluasi = ? AND l.anggota_rombel_id = n.anggota_rombel_id
            WHERE n.pembelajaran_id = ?
            ORDER BY n.anggota_rombel_id
        ", [$sekolahId, $semester->semester_id, $matev['id_evaluasi'], $pembelajaran->pembelajaran_id]));
        // CP dimatikan untuk rombel ini → deskripsi tidak dikirim dan perubahannya tidak dihitung.
        $kirimDeskripsi = $this->kirimDeskripsi($pembelajaran->rombongan_belajar_id);
        $berbeda = fn ($n) => $n->nilai_kirim === null || (int) $n->nilai_kirim !== (int) $n->nilai
            || ($kirimDeskripsi && (int) $n->desk_beda === 1);
        // Panggilan lanjutan (sisa > 0): mode perubahan otomatis melanjutkan karena yang sudah terkirim tidak lagi
        // berbeda; mode semua melanjutkan dari urutan ke-"lewati" (urutan tetap: anggota_rombel_id).
        $lewati = request()->boolean('semua') ? max(0, (int) request()->input('lewati')) : 0;
        $kirim = request()->boolean('semua') ? $nilai->slice($lewati)->values() : $nilai->filter($berbeda)->values();

        // Tidak ada nilai baru/berubah dan mata evaluasinya sudah pernah terkirim → tidak perlu request ke Dapodik.
        if ($kirim->isEmpty() && (int) $matev['status'] === 1) {
            return response()->json(['ok' => true, 'mapel' => $pembelajaran->nama_mata_pelajaran, 'dikirim' => 0, 'gagal' => 0,
                'sisa' => 0, 'lewati' => $lewati, 'dilewati' => $nilai->count(), 'pesan' => null, 'saran' => null]);
        }

        // 1) Mata evaluasi — isi sama dengan SinkronisasiController::kirim_nilai.
        $kirimMatev = $matev;
        unset($kirimMatev['status']);
        $kirimMatev['last_update'] = Carbon::now()->addHour(6);
        $kirimMatev['last_sync'] = Carbon::now()->addMinutes(330);
        $kirimMatev['updater_id'] = $updaterId;
        $kirimMatev['nm_mata_evaluasi'] = Str::limit($matev['nm_mata_evaluasi'], 40);
        try {
            $response = $http()->post($url.'/WebService/postMatevRapor'.$query, $kirimMatev);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Dapodik tidak bisa dihubungi: '.$e->getMessage(),
                'saran' => $this->saran('koneksi', $url), 'jenis' => 'koneksi'], 422);
        }
        $body = $this->bacaJson($response);
        if (!$response->successful() || !($body->success ?? false)) {
            $pesan = $this->pesanDapodik($response, $body) ?: 'Mata evaluasi ditolak Dapodik (HTTP '.$response->status().').';
            // jenis=koneksi (IP/token/HTTP 401/403): mapel lain pasti gagal juga → halaman berhenti.
            // jenis=mapel: hanya mapel ini yang ditolak (mis. pembelajaran sudah tidak ada di Dapodik) → lanjut.
            $global = in_array($response->status(), [401, 403], true) || preg_match('/\bip\b|token|unauthor/i', $pesan);

            return response()->json([
                'message' => $this->pesanRamah($pesan),
                'teknis' => $pesan,
                'saran' => $this->saran($pesan, $url),
                'jenis' => $global ? 'koneksi' : 'mapel',
            ], 422);
        }
        DB::table('dapodik.matev_rapor')->where('id_evaluasi', $matev['id_evaluasi'])->update(['status' => 1]);

        // 2) Nilai — paralel per kelompok, isi per nilai sama dengan cara lama.

        $berhasil = [];
        $gagal = 0;
        $pesanGagal = null;
        $terputus = false;
        $sisa = 0;
        $diproses = 0;
        $batas = microtime(true) + $this->batasDetik;
        $urlNilai = $url.'/WebService/postNilai'.$query.'&table=rapor';
        // Deskripsi capaian kompetensi → ket_kognitif (≤ 300 karakter). Dihitung sekali per siswa.
        $kirim->each(function ($n) use ($kirimDeskripsi) {
            $n->deskripsi = $kirimDeskripsi ? $this->ringkasDeskripsi($n->desk_p, $n->desk_k) : null;
            // Sidik yang dicatat: NULL = terkirim tanpa deskripsi, sehingga bila CP diaktifkan lagi nilai ini
            // otomatis masuk daftar Kirim Ulang.
            $n->md5_catat = $kirimDeskripsi ? $n->desk_md5 : null;
        });
        // Dimatikan untuk sisa panggilan ini bila Dapodik berulang kali menolak nilai yang berdeskripsi tetapi
        // menerimanya tanpa deskripsi (mis. versi Dapodik yang belum mengenal ket_kognitif).
        $pakaiDeskripsi = true;
        $tolakDeskripsi = 0;
        $pesanDeskripsi = null;
        $denganDeskripsi = 0;
        // Isi per nilai sama dengan cara lama, ditambah ket_kognitif bila siswa punya deskripsi.
        $isi = function ($n, bool $deskripsi) use ($matev, $updaterId) {
            $now = Carbon::now()->timezone('UTC');
            $data = [
                'nilai_id' => $n->nilai_akhir_id,
                'id_evaluasi' => $matev['id_evaluasi'],
                'anggota_rombel_id' => $n->anggota_rombel_id,
                'nilai_kognitif_angka' => $n->nilai,
                'create_date' => $now->copy()->subHour(),
                'last_update' => $now,
                'soft_delete' => 0,
                'last_sync' => $now->copy()->subMinutes(30),
                'updater_id' => $updaterId,
            ];
            if ($deskripsi && $n->deskripsi !== null) {
                $data['ket_kognitif'] = $n->deskripsi;
            }

            return $data;
        };
        $diterima = function ($res) {
            return $res instanceof Response && $res->successful() && ($this->bacaJson($res)->success ?? false);
        };
        // Satu nilai, berurutan. Bila ditolak padahal berdeskripsi, dicoba sekali lagi tanpa deskripsi.
        // Mengembalikan [Response, terkirim dengan deskripsi?, tadi ditolak karena sibuk?]; melempar bila terputus.
        $kirimSatu = function ($n) use ($http, $urlNilai, $isi, $diterima, &$pakaiDeskripsi, &$tolakDeskripsi, &$pesanDeskripsi) {
            $adaDeskripsi = $pakaiDeskripsi && $n->deskripsi !== null;
            $res = $http()->post($urlNilai, $isi($n, $adaDeskripsi));
            // Diterima saat diulang dengan isi yang sama → tadi ditolak karena Dapodik sibuk (bukan karena datanya).
            if ($diterima($res)) {
                return [$res, $adaDeskripsi, true];
            }
            if (!$adaDeskripsi) {
                return [$res, false, false];
            }
            $tanpa = $http()->post($urlNilai, $isi($n, false));
            if ($diterima($tanpa)) {
                $pesanDeskripsi ??= $this->pesanDapodik($res, $this->bacaJson($res)) ?: 'HTTP '.$res->status();
                if (++$tolakDeskripsi >= 3) {
                    $pakaiDeskripsi = false;
                }
            }

            return [$tanpa, false, false];
        };

        // Kirim PARALEL per kelompok: waktu tunggu jaringan tidak lagi dijumlahkan satu per satu. Dapodik tidak
        // dibanjiri karena satu kelompok selesai dulu sebelum kelompok berikutnya, dan besar kelompok menyesuaikan.
        $paralel = max($this->paralelMin, min($this->paralelMaks, (int) request()->input('paralel', $this->paralel)));
        $acuanMs = null;     // waktu kelompok penuh tercepat — acuan "Dapodik sedang lancar"
        $lajuLama = null;    // nilai/detik sebelum dicoba naik
        $mencobaNaik = false;
        $mentok = false;     // menaikkan tidak menambah laju → jangan coba naik lagi di panggilan ini
        $totalMs = 0;
        $jumlahKelompok = 0;
        $daftar = $kirim->values();
        $mulaiKirim = microtime(true);
        while ($diproses < $daftar->count()) {
            // Berhenti rapi sebelum batas waktu PHP-FPM (60 dtk di VPS); halaman memanggil lagi untuk sisanya.
            if ($diproses > 0 && microtime(true) > $batas) {
                $sisa = $kirim->count() - $diproses;
                break;
            }
            $kelompok = $daftar->slice($diproses, $paralel);
            $pakai = $pakaiDeskripsi;
            $t0 = microtime(true);
            $hasil = Http::pool(fn (Pool $pool) => $kelompok->map(fn ($n) => $pool->as($n->anggota_rombel_id)
                ->withToken($token)->acceptJson()->connectTimeout(5)->timeout(30)
                ->post($urlNilai, $isi($n, $pakai)))->all());
            $ms = (microtime(true) - $t0) * 1000;
            $totalMs += $ms;
            $jumlahKelompok++;
            $ulang = [];
            $sibuk = 0;
            foreach ($kelompok as $n) {
                $diproses++;
                $res = $hasil[$n->anggota_rombel_id] ?? null;
                if ($diterima($res)) {
                    $berhasil[] = $n;
                    $denganDeskripsi += $pakai && $n->deskripsi !== null ? 1 : 0;
                } elseif ($res instanceof Response) {
                    $ulang[] = [$n, $res]; // ditolak saat paralel → dicoba lagi satu per satu di bawah
                } else {
                    $terputus = true;
                    $pesanGagal ??= 'Koneksi ke Dapodik terputus: '.($res instanceof \Throwable ? $res->getMessage() : 'tidak ada jawaban');
                    $gagal++;
                }
            }

            // Yang ditolak (mis. Dapodik sedang sibuk, atau deskripsinya tidak diterima) dicoba ulang berurutan —
            // langsung per kelompok supaya kelompok berikutnya sudah tahu bila deskripsi harus ditinggalkan.
            // Bila tetap ditolak, pesan Dapodik dilaporkan dan nilai itu tetap "belum terkirim".
            foreach ($ulang as [$n, $res]) {
                $pakaiIni = false;
                if (!$terputus) {
                    try {
                        [$res, $pakaiIni, $sementara] = $kirimSatu($n);
                        $sibuk += $sementara ? 1 : 0;
                    } catch (\Throwable $e) {
                        $terputus = true;
                        $pesanGagal ??= 'Koneksi ke Dapodik terputus: '.$e->getMessage();
                    }
                }
                if (!$terputus && $diterima($res)) {
                    $berhasil[] = $n;
                    $denganDeskripsi += $pakaiIni ? 1 : 0;
                } else {
                    $gagal++;
                    $pesanGagal ??= $this->pesanRamah($this->pesanDapodik($res, $this->bacaJson($res)) ?: 'HTTP '.$res->status());
                }
            }
            if ($terputus) {
                $gagal += $kirim->count() - $diproses;
                $diproses = $kirim->count();
                break;
            }

            // Atur besar kelompok berikutnya (hanya dinilai dari kelompok penuh):
            // - ditolak karena sibuk (berhasil saat diulang) atau jauh lebih lambat dari biasanya → turun separuh;
            // - baru saja dinaikkan tapi laju tidak bertambah ≥15% → kembali turun 2 dan berhenti mencoba naik;
            // - selain itu coba naik 2.
            if ($sibuk > 0) {
                $paralel = max($this->paralelMin, intdiv($paralel, 2));
                $mencobaNaik = false;
            } elseif ($kelompok->count() === $paralel) {
                $laju = $paralel / max($ms, 1);
                $lambat = $acuanMs !== null && $ms > $acuanMs * 2.5 * $paralel / $this->paralel;
                $acuanMs = $acuanMs === null ? $ms * $this->paralel / $paralel : min($acuanMs, $ms * $this->paralel / $paralel);
                if ($lambat) {
                    $paralel = max($this->paralelMin, intdiv($paralel, 2));
                    $mencobaNaik = false;
                } elseif ($mencobaNaik && $laju < $lajuLama * 1.15) {
                    $paralel = max($this->paralelMin, $paralel - 2);
                    $mencobaNaik = false;
                    $mentok = true;
                } elseif (!$mentok && $paralel < $this->paralelMaks) {
                    $lajuLama = $laju;
                    $paralel = min($this->paralelMaks, $paralel + 2);
                    $mencobaNaik = true;
                } else {
                    $mencobaNaik = false;
                }
            }
        }
        $this->catat($berhasil, $matev, $pembelajaran, $sekolahId, $semester->semester_id);
        $adaDeskripsi = collect($berhasil)->whereNotNull('deskripsi')->count();

        return response()->json([
            'ok' => $gagal === 0,
            'mapel' => $pembelajaran->nama_mata_pelajaran,
            'dikirim' => count($berhasil),
            'kirim_deskripsi' => $kirimDeskripsi,
            'deskripsi' => $denganDeskripsi,
            // Siswa berdeskripsi yang nilainya masuk tetapi deskripsinya ditolak Dapodik.
            'tanpa_deskripsi' => $adaDeskripsi - $denganDeskripsi,
            'pesan_deskripsi' => $adaDeskripsi > $denganDeskripsi
                ? 'Dapodik tidak menerima deskripsi untuk '.($adaDeskripsi - $denganDeskripsi).' siswa, nilainya tetap terkirim tanpa deskripsi.'
                    .($pesanDeskripsi ? ' Pesan Dapodik: '.$this->pesanRamah($pesanDeskripsi) : '')
                : null,
            'gagal' => $gagal,
            'sisa' => $sisa,
            'lewati' => $lewati + $diproses,
            // Untuk panggilan berikutnya & info kecepatan di halaman.
            'paralel' => $paralel,
            'ms_respon' => $jumlahKelompok ? (int) round($totalMs / $jumlahKelompok) : null,
            'detik' => round(microtime(true) - $mulaiKirim, 1),
            'dilewati' => $nilai->count() - $kirim->count(),
            'pesan' => $pesanGagal,
            'saran' => $pesanGagal ? $this->saran($terputus ? 'koneksi' : $pesanGagal, $url) : null,
        ]);
    }

    /**
     * POST api/kirim-nilai-dapodik/opsi-deskripsi — aktif/matikan pengiriman deskripsi (CP) sebagai ket_kognitif.
     * semua=1: untuk semua rombel semester ini; selain itu rombongan_belajar_id (satu id atau daftar id).
     */
    public function opsiDeskripsi()
    {
        if ($tolak = $this->tidakBerhak()) {
            return $tolak;
        }
        if (!$this->adaTabelOpsi()) {
            return response()->json(['message' => 'Tabel pengaturan belum dibuat. Jalankan pembaruan basis data (php artisan migrate) terlebih dahulu.'], 422);
        }
        $sekolahId = request()->user()->sekolah_id;
        $semester = $this->semester();
        $aktif = request()->boolean('aktif');
        $rombel = RombonganBelajar::where('sekolah_id', $sekolahId)->where('semester_id', $semester->semester_id)
            ->whereIn('jenis_rombel', [1, 16]);
        if (!request()->boolean('semua')) {
            $rombel->whereIn('rombongan_belajar_id', (array) request()->input('rombongan_belajar_id'));
        }
        $ids = $rombel->pluck('rombongan_belajar_id')->all();
        if (!$ids) {
            return response()->json(['message' => 'Rombongan belajar tidak ditemukan.'], 422);
        }
        $sekarang = Carbon::now();
        DB::transaction(function () use ($ids, $sekolahId, $aktif, $sekarang) {
            foreach (array_chunk($ids, 200) as $potong) {
                DB::table('dapodik_kirim_opsi')->whereIn('rombongan_belajar_id', $potong)->delete();
                DB::table('dapodik_kirim_opsi')->insert(array_map(fn ($id) => [
                    'rombongan_belajar_id' => $id,
                    'sekolah_id' => $sekolahId,
                    'kirim_deskripsi' => $aktif,
                    'updated_at' => $sekarang,
                ], $potong));
            }
        });

        return response()->json([
            'ok' => true,
            'jumlah' => count($ids),
            'aktif' => $aktif,
            'message' => 'Kirim deskripsi (CP) '.($aktif ? 'diaktifkan' : 'dimatikan').' untuk '.count($ids).' kelas.',
        ]);
    }

    // ------------------------------------------------------------------------------------------------------------

    /**
     * Tabel dapodik_kirim_opsi sudah dibuat? Bila kode sudah diperbarui tetapi migrasi belum dijalankan, halaman tetap
     * bekerja dengan bawaan (CP dikirim) alih-alih galat SQL di tengah pengiriman.
     */
    private function adaTabelOpsi(): bool
    {
        return $this->adaTabelOpsi ??= Schema::hasTable('dapodik_kirim_opsi');
    }

    private ?bool $adaTabelOpsi = null;

    /**
     * Memoize (PostgreSQL 14+) punya bug "ERROR: cache entry already complete" — terjadi di PG 16.1 pada kueri
     * ringkasan halaman ini. Tanpa memoize hasilnya sama dan tetap cepat. Hanya berlaku untuk koneksi request ini.
     */
    private function matikanMemoize(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        if ((int) DB::selectOne('SHOW server_version_num')->server_version_num >= 140000) {
            DB::statement('SET enable_memoize = off');
        }
    }

    /** Deskripsi (CP) ikut dikirim untuk rombel ini? Bawaan: ya. */
    private function kirimDeskripsi(string $rombelId): bool
    {
        if (!$this->adaTabelOpsi()) {
            return true;
        }
        $nilai = DB::table('dapodik_kirim_opsi')->where('rombongan_belajar_id', $rombelId)->value('kirim_deskripsi');

        return $nilai === null ? true : (bool) $nilai;
    }

    /** Simpan catatan nilai yang berhasil dikirim (hapus lalu sisip, tanpa ON CONFLICT). */
    private function catat(array $berhasil, array $matev, Pembelajaran $p, string $sekolahId, string $semesterId): void
    {
        if (!$berhasil) {
            return;
        }
        $sekarang = Carbon::now();
        DB::transaction(function () use ($berhasil, $matev, $p, $sekolahId, $semesterId, $sekarang) {
            foreach (array_chunk($berhasil, 200) as $potong) {
                DB::table('dapodik_kirim_nilai')->where('id_evaluasi', $matev['id_evaluasi'])
                    ->whereIn('anggota_rombel_id', array_column($potong, 'anggota_rombel_id'))->delete();
                DB::table('dapodik_kirim_nilai')->insert(array_map(fn ($n) => [
                    'dapodik_kirim_nilai_id' => (string) Str::uuid(),
                    'sekolah_id' => $sekolahId,
                    'semester_id' => $semesterId,
                    'rombongan_belajar_id' => $p->rombongan_belajar_id,
                    'pembelajaran_id' => $p->pembelajaran_id,
                    'id_evaluasi' => $matev['id_evaluasi'],
                    'anggota_rombel_id' => $n->anggota_rombel_id,
                    'nilai_akhir_id' => $n->nilai_akhir_id,
                    'nilai' => (int) $n->nilai,
                    // Dicatat juga bila Dapodik menolak deskripsinya, supaya tidak terus-menerus jadi "Kirim Ulang".
                    'deskripsi_md5' => $n->md5_catat,
                    'dikirim_at' => $sekarang,
                ], $potong));
            }
        });
    }

    /**
     * Ringkasan per pembelajaran rapor (kelompok_id & no_urut terisi, bukan sub-mapel — sama dengan cara lama):
     * mata evaluasi, jumlah nilai sekarang, yang sama dengan terakhir dikirim, yang berubah, waktu kirim terakhir.
     */
    private function ringkasanMapel(string $sekolahId, string $semesterId, ?string $rombelId = null): array
    {
        $saringRombel = $rombelId ? 'AND p.rombongan_belajar_id = ?' : '';
        $param = [$sekolahId, $semesterId, $sekolahId, $semesterId];
        if ($rombelId) {
            $param[] = $rombelId;
        }

        return DB::select("
            SELECT p.rombongan_belajar_id, p.pembelajaran_id, p.nama_mata_pelajaran AS nama_mapel, p.no_urut,
                COALESCE(gp.nama, g.nama) AS guru,
                m.id_evaluasi, m.nm_mata_evaluasi, COALESCE(m.status, 0) AS matev_status,
                COUNT(n.anggota_rombel_id) AS nilai_total,
                SUM(CASE WHEN l.nilai IS NOT NULL AND l.nilai = n.nilai THEN 1 ELSE 0 END) AS sama,
                SUM(CASE WHEN l.nilai IS NOT NULL AND l.nilai <> n.nilai THEN 1 ELSE 0 END) AS berubah,
                SUM(CASE WHEN l.nilai IS NOT NULL AND l.nilai = n.nilai AND {$this->sqlDeskripsiBeda()} THEN 1 ELSE 0 END) AS deskripsi_berubah,
                MAX(l.dikirim_at) AS terakhir
            FROM pembelajaran p
            LEFT JOIN guru g ON g.guru_id = p.guru_id
            LEFT JOIN guru gp ON gp.guru_id = p.guru_pengajar_id
            LEFT JOIN ({$this->sqlMatev()}) m ON m.pembelajaran_id = p.pembelajaran_id
            LEFT JOIN ({$this->sqlNilai()}) n ON n.pembelajaran_id = p.pembelajaran_id
            LEFT JOIN dapodik_kirim_nilai l ON l.id_evaluasi = m.id_evaluasi AND l.anggota_rombel_id = n.anggota_rombel_id
            WHERE p.sekolah_id = ? AND p.semester_id = ? {$saringRombel}
                AND p.deleted_at IS NULL AND p.kelompok_id IS NOT NULL AND p.no_urut IS NOT NULL
                AND p.induk_pembelajaran_id IS NULL
            GROUP BY p.rombongan_belajar_id, p.pembelajaran_id, p.nama_mata_pelajaran, p.no_urut, gp.nama, g.nama,
                m.id_evaluasi, m.nm_mata_evaluasi, m.status
            ORDER BY p.no_urut, p.nama_mata_pelajaran
        ", $param);
    }

    /** Satu mata evaluasi per pembelajaran (bila ganda: yang sudah terkirim, lalu yang terbaru). */
    private function sqlMatev(): string
    {
        return 'SELECT DISTINCT ON (pembelajaran_id) id_evaluasi, pembelajaran_id, nm_mata_evaluasi, status
            FROM dapodik.matev_rapor WHERE pembelajaran_id IS NOT NULL
            ORDER BY pembelajaran_id, status DESC, last_update DESC';
    }

    /**
     * Nilai rapor sekarang, satu per (pembelajaran, siswa). Butuh 2 parameter: sekolah_id, semester_id (disaring di
     * dalam subkueri supaya nilai semester lain tidak ikut dibaca).
     * Kompetensi sama dengan cara lama: nilai pengetahuan (1) bila mapel itu punya, selain itu Kurikulum Merdeka (4).
     * Siswa yang sudah keluar rombel (anggota_rombel terhapus) tidak dikirim.
     * Ikut dibaca: deskripsi capaian kompetensi (desk_p = capaian, desk_k = perlu peningkatan) dan sidik md5-nya.
     */
    private function sqlNilai(): string
    {
        return "SELECT DISTINCT ON (n.pembelajaran_id, n.anggota_rombel_id)
                n.nilai_akhir_id, n.pembelajaran_id, n.anggota_rombel_id, n.nilai,
                d.deskripsi_pengetahuan AS desk_p, d.deskripsi_keterampilan AS desk_k,
                md5(COALESCE(d.deskripsi_pengetahuan, '') || '|' || COALESCE(d.deskripsi_keterampilan, '')) AS desk_md5
            FROM nilai_akhir n
            JOIN anggota_rombel ar ON ar.anggota_rombel_id = n.anggota_rombel_id AND ar.deleted_at IS NULL
            LEFT JOIN deskripsi_mata_pelajaran d ON d.pembelajaran_id = n.pembelajaran_id
                AND d.anggota_rombel_id = n.anggota_rombel_id AND d.deleted_at IS NULL
            WHERE n.sekolah_id = ? AND ar.semester_id = ? AND n.deleted_at IS NULL
                AND n.kompetensi_id = CASE WHEN EXISTS (
                    SELECT 1 FROM nilai_akhir k
                    WHERE k.pembelajaran_id = n.pembelajaran_id AND k.kompetensi_id = 1 AND k.deleted_at IS NULL
                ) THEN 1 ELSE 4 END
            ORDER BY n.pembelajaran_id, n.anggota_rombel_id, n.updated_at DESC NULLS LAST, d.updated_at DESC NULLS LAST";
    }

    /**
     * Deskripsi sekarang (n.desk_md5) berbeda dengan yang tercatat terkirim (l). Catatan lama tanpa sidik dianggap
     * "dikirim tanpa deskripsi": sama dengan md5('|') = siswa tanpa deskripsi.
     */
    private function sqlDeskripsiBeda(): string
    {
        return "COALESCE(l.deskripsi_md5, md5('|')) <> n.desk_md5";
    }

    /**
     * Deskripsi rapor (capaian + perlu peningkatan, seperti di cetak rapor) → satu teks ≤ 300 karakter, batas kolom
     * ket_kognitif di Dapodik. Bila terlalu panjang, keduanya dipendekkan di batas koma/kalimat supaya bagian
     * "perlu peningkatan" tidak hilang. Null bila siswa tidak punya deskripsi.
     */
    private function ringkasDeskripsi(?string $capaian, ?string $perlu, int $maks = 300): ?string
    {
        $bersih = fn ($s) => trim((string) preg_replace('/\s+/u', ' ', (string) $s));
        $akhiri = fn ($s) => $s === '' || preg_match('/[.!?]$/u', $s) ? $s : $s.'.';
        $a = $akhiri($bersih($capaian));
        $b = $akhiri($bersih($perlu));
        if ($a === '' || $b === '') {
            $satu = $a.$b;

            return $satu === '' ? null : $this->potongDeskripsi($satu, $maks);
        }
        $ruang = $maks - 1; // satu spasi pemisah
        if (mb_strlen($a) + mb_strlen($b) > $ruang) {
            $a = $this->potongDeskripsi($a, max(intdiv($ruang, 2), $ruang - mb_strlen($b)));
            $b = $this->potongDeskripsi($b, $ruang - mb_strlen($a));
        }

        return $a.' '.$b;
    }

    /** Potong ke ≤ $maks karakter: di koma/titik terakhir bila tidak terlalu pendek, selain itu di batas kata + "...". */
    private function potongDeskripsi(string $s, int $maks): string
    {
        if (mb_strlen($s) <= $maks) {
            return $s;
        }
        $awal = mb_substr($s, 0, $maks - 1);
        $koma = max((int) mb_strrpos($awal, ', '), (int) mb_strrpos($awal, '. '), (int) mb_strrpos($awal, '; '));
        if ($koma >= $maks * 0.6) {
            return rtrim(mb_substr($awal, 0, $koma), ' ,;.').'.';
        }
        $awal = mb_substr($s, 0, $maks - 3);
        $spasi = (int) mb_strrpos($awal, ' ');

        return rtrim($spasi >= $maks * 0.6 ? mb_substr($awal, 0, $spasi) : $awal, ' ,;.').'...';
    }

    private function statusRombel(array $r): string
    {
        $tercatat = $r['nilai_terkirim'] + $r['nilai_berubah'] > 0;
        if ($r['mapel'] === 0) {
            return 'tanpa_mapel';
        }
        if ($r['nilai_total'] === 0) {
            return 'tanpa_nilai';
        }
        if (!$tercatat) {
            return $r['matev_terkirim'] > 0 ? 'lama' : 'belum';
        }
        // Mapel tanpa nilai tidak dikirim, jadi tidak dihitung sebagai perubahan.
        if ($r['nilai_berubah'] > 0 || $r['nilai_baru'] > 0 || $r['deskripsi_berubah'] > 0) {
            return 'berubah';
        }

        return 'terkirim';
    }

    /** "localhost:5774/" → "http://localhost:5774"; buang akhiran /WebService yang kadang ikut ditempel. */
    private function rapikanUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'http://'.$url;
        }
        $url = rtrim($url, '/');

        return preg_replace('#/webservice(/.*)?$#i', '', $url);
    }

    /**
     * IP yang dipakai server e-Rapor saat menghubungi host Dapodik — IP inilah yang dicocokkan Dapodik dengan daftar
     * Web Service (kecuali ada NAT/Docker di antaranya). Null bila tidak terjangkau.
     */
    private function ipKeluar(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT) ?: 80;
        if (!$host) {
            return null;
        }
        $sambung = @stream_socket_client('tcp://'.$host.':'.$port, $errno, $errstr, 3);
        if (!$sambung) {
            return null;
        }
        $lokal = stream_socket_get_name($sambung, false);
        fclose($sambung);

        return $lokal ? preg_replace('/:\d+$/', '', $lokal) : null;
    }

    private function bacaJson(Response $response): ?object
    {
        $body = $response->object();
        if (is_object($body)) {
            return $body;
        }
        // Sebagian versi Dapodik menempelkan teks lain di luar JSON (cara lama juga membacanya begini).
        $potong = get_string_between($response->body(), '{', '}');

        return $potong !== '' ? (json_decode('{'.$potong.'}') ?: null) : null;
    }

    private function pesanDapodik(Response $response, ?object $body): ?string
    {
        $pesan = $body->message ?? $body->msg ?? $body->error ?? null;
        if (is_string($pesan) && trim($pesan) !== '') {
            return trim($pesan);
        }
        if (!$response->successful()) {
            $teks = trim(strip_tags($response->body()));

            return $teks !== '' ? Str::limit($teks, 200) : null;
        }

        return null;
    }

    /** Galat basis data Dapodik yang umum → kalimat yang dimengerti operator. Selain itu pesan apa adanya. */
    private function pesanRamah(string $pesan): string
    {
        $p = Str::lower($pesan);
        if (str_contains($p, 'foreign key') && str_contains($p, 'pembelajaran')) {
            return 'Pembelajaran ini tidak ditemukan di Dapodik (kemungkinan sudah dihapus atau diganti di Dapodik).';
        }
        if (str_contains($p, 'foreign key') && str_contains($p, 'rombongan_belajar')) {
            return 'Rombongan belajar ini tidak ditemukan di Dapodik (kemungkinan sudah dihapus atau diganti di Dapodik).';
        }
        if (str_contains($p, 'foreign key') && str_contains($p, 'anggota_rombel')) {
            return 'Ada siswa yang tidak terdaftar di rombel ini menurut Dapodik.';
        }

        return $pesan;
    }

    /** Saran perbaikan dalam bahasa sehari-hari, ditebak dari pesan galat. */
    private function saran(string $pesan, string $url): array
    {
        $p = Str::lower($pesan);
        $lokal = in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1'], true);
        if (str_contains($p, 'foreign key')) {
            return [
                'Data di e-Rapor sudah tidak sama dengan Dapodik. Jalankan Sinkronisasi → Ambil Data Dapodik terlebih dahulu, lalu kirim lagi.',
                'Bila pembelajaran/rombel ini memang sudah dihapus di Dapodik, hapus atau perbaiki juga di e-Rapor.',
            ];
        }
        if (preg_match('/\bip\b/', $p)) {
            return [
                'Dapodik mencocokkan IP KOMPUTER/SERVER e-Rapor yang mengirim permintaan, bukan alamat yang Anda buka di browser.',
                $lokal
                    ? 'URL memakai localhost, jadi Dapodik melihat IP 127.0.0.1. Pakai token dari baris Web Service yang IP-nya "localhost" / 127.0.0.1.'
                    : 'Di Dapodik → Pengaturan → Web Service, ubah IP Address baris aplikasi ini menjadi IP server e-Rapor yang tertera di bawah, lalu Simpan.',
                'Pastikan token yang diisi di sini berasal dari baris yang sama dengan IP tersebut.',
            ];
        }
        if (str_contains($p, 'token') || str_contains($p, 'unauthor') || $p === 'http401' || $p === 'http403') {
            return [
                'Token tidak cocok. Buka Dapodik → Pengaturan → Web Service, pilih baris aplikasi e-Rapor, klik Salin Token, lalu tempel di sini.',
                'Jangan sampai ada spasi di awal/akhir token.',
            ];
        }
        if (str_contains($p, 'npsn') || str_contains($p, 'semester')) {
            return [
                'NPSN atau semester tidak cocok dengan Dapodik. Pastikan Dapodik yang dihubungi milik sekolah ini dan semester aktif sama.',
            ];
        }
        if ($p === 'koneksi') {
            return [
                'Pastikan aplikasi Dapodik sedang berjalan dan bisa dibuka di browser komputer tempat Dapodik terpasang.',
                $lokal
                    ? 'localhost berarti Dapodik harus terpasang di KOMPUTER YANG SAMA dengan server e-Rapor. Bila berbeda, isi dengan IP komputer Dapodik, contoh http://192.168.1.10:5774'
                    : 'Periksa IP & port (bawaan 5774) dan pastikan firewall komputer Dapodik mengizinkan port tersebut.',
                'Tulis URL tanpa garis miring di akhir, contoh http://localhost:5774',
            ];
        }
        if ($p === 'http404') {
            return ['Alamat ditemukan tetapi bukan Web Service Dapodik. Periksa port (bawaan 5774).'];
        }

        return ['Periksa kembali URL dan token, lalu coba lagi. Bila tetap gagal, lihat rincian teknis di bawah.'];
    }

    private function waktu($nilai): ?string
    {
        return $nilai ? Carbon::parse($nilai)->translatedFormat('d M Y H:i') : null;
    }

    private function semester(): Semester
    {
        return Semester::find(request()->semester_id) ?? Semester::where('periode_aktif', 1)->firstOrFail();
    }

    private function tidakBerhak()
    {
        $semester = Semester::find(request()->semester_id) ?? Semester::where('periode_aktif', 1)->first();
        if (!$semester || !request()->user()?->hasRole('admin', $semester->nama)) {
            return response()->json(['message' => 'Halaman ini hanya untuk Administrator.'], 403);
        }

        return null;
    }
}
