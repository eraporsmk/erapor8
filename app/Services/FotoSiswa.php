<?php

namespace App\Services;

use App\Models\PesertaDidik;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Foto siswa (pas foto rapor).
 *
 * - Satu bentuk penyimpanan untuk semua jalur unggah: dipotong tengah 3:4, diperkecil ke 450 x 600 px, JPEG.
 *   Kotak Pas Foto di cover rapor bawaan 30 x 40 mm, jadi foto dari HP (4–8 MB) tidak perlu disimpan utuh dan PDF tetap ringan.
 * - Nama berkas `profile-photos/pd-{peserta_didik_id}-{hash}.jpg`; foto lama siswa itu (pola nama sama) dihapus.
 * - Unggah ZIP: nama berkas = NISN atau NIS (kolom no_induk), mis. 0081234567.jpg. Dicocokkan hanya dengan siswa
 *   aktif sekolah itu di semester terpilih.
 * - Tampil/tidaknya foto di rapor: setting `foto_rapor` ('1' / '0') per sekolah, diatur Admin.
 * - Ukuran & letak kotak foto di cover: setting `foto_cover` (JSON lebar/tinggi/x/y dalam mm) per sekolah, diatur Admin di
 *   Pengaturan Umum. Lihat aturCover() & tataCover().
 * - Transkrip nilai: setting `transkrip_foto` (tampil/tidak, bawaan mati) & `transkrip_foto_atur` (JSON mm) per sekolah.
 *   Menyala tetapi siswa belum berfoto → kotak kosong "Pas Foto 3 x 4". Lihat tataTranskrip().
 */
class FotoSiswa
{
    public const LEBAR = 450;
    public const TINGGI = 600;
    public const MAKS_BERKAS = 400; // batas isi ZIP yang diproses sekali unggah
    private const EKSTENSI = ['jpg', 'jpeg', 'png'];

    /** Kotak foto cover bawaan: 3 x 4 cm, tanpa geser. x: + kanan / - kiri, y: + bawah / - atas (mm). */
    public const COVER_BAWAAN = ['lebar' => 30, 'tinggi' => 40, 'x' => 0, 'y' => 0];
    /** Batas isian (mm). Geser kiri/atas dibatasi lagi oleh ruang yang tersedia, lihat batasCover(). */
    public const COVER_BATAS = ['lebar' => [20, 45], 'tinggi' => [25, 60], 'x' => [-40, 12], 'y' => [-8, 30]];
    // Tata letak baris foto + tanda tangan di halaman identitas (isi halaman A4 = 180 mm):
    private const COVER_ISI = 180.0;     // lebar isi halaman
    private const COVER_TTD = 90.0;      // kolom tanda tangan kepala sekolah (50%)
    private const COVER_PLH = 12.6;      // kolom "Plh."/"Plt." (7%)
    private const COVER_CELAH = 3.0;     // jarak kotak foto ke kolom "Plh." saat x = 0
    private const COVER_JARAK_ATAS = 8.0; // jarak baris ini dari tabel data di atasnya (dulu margin-top 30px)

    /** Batas geser kiri bergantung lebar kotak (kotak tidak boleh keluar dari tepi kiri halaman). */
    public static function batasCover(float $lebar): array
    {
        $batas = self::COVER_BATAS;
        $ruangKiri = self::COVER_ISI - self::COVER_TTD - self::COVER_PLH - self::COVER_CELAH - $lebar - 2;
        $batas['x'][0] = max($batas['x'][0], -floor($ruangKiri));
        return $batas;
    }

    /** Ukuran & geser kotak foto cover sekolah ini (mm), sudah dibatasi. */
    public static function aturCover($sekolah_id): array
    {
        $isi = json_decode((string) get_setting('foto_cover', $sekolah_id), true);
        return self::rapikanCover(is_array($isi) ? $isi : []);
    }

    /** Bulatkan ke 0,5 mm & paksa masuk batas; nilai yang tidak ada / bukan angka = bawaan. */
    public static function rapikanCover(array $isi): array
    {
        return self::rapikan($isi, self::COVER_BAWAAN, self::COVER_BATAS, [self::class, 'batasCover']);
    }

    /**
     * Angka siap pakai untuk baris foto + TTD kepala sekolah di cetak/identitas_peserta_didik.
     * mPDF mengabaikan margin negatif pada tabel/div, jadi geser dibuat dengan lebar kolom & padding:
     * - kiri/kanan : lebar kolom kosong di kiri & celah kanan kotak; geser kanan > celah memakan kolom "Plh.".
     * - bawah      : padding-top sel foto.
     * - atas       : jarak baris ke tabel di atasnya dikurangi, sel TTD diberi padding-top sama → TTD tetap di tempat.
     */
    public static function tataCover($sekolah_id): array
    {
        $c = self::aturCover($sekolah_id);
        $ruang = self::COVER_ISI - self::COVER_TTD - self::COVER_PLH; // kolom kosong + kolom foto
        $celah = self::COVER_CELAH - $c['x'];
        $plh = self::COVER_PLH + min(0, $celah);
        // +1 mm kelonggaran: garis kotak membuat isi sedikit melebihi lebar kotak; tanpa ini mPDF melebarkan kolom foto
        // dengan mengambil dari kolom TTD (TTD kepala sekolah ikut bergeser). Kotak rata kanan, jadi tidak tampak.
        $kolomFoto = $c['lebar'] + max(0, $celah) + 1;
        $kiri = $ruang + self::COVER_PLH - $plh - $kolomFoto;
        $naik = max(0, -$c['y']);
        $persen = fn ($mm) => round($mm / self::COVER_ISI * 100, 3);
        return [
            'lebar' => $c['lebar'],
            'tinggi' => $c['tinggi'],
            'jarak_atas' => self::COVER_JARAK_ATAS - $naik,
            'kiri' => $persen($kiri),
            'kolom_foto' => $persen($kolomFoto),
            'plh' => $persen($plh),
            'celah' => max(0, $celah),
            'foto_atas' => max(0, $c['y']),
            'ttd_atas' => $naik,
            // tulisan di kotak kosong, mis. "3 x 4" (cm)
            'label' => str_replace('.', ',', ($c['lebar'] / 10) . ' x ' . ($c['tinggi'] / 10)),
        ];
    }

    /** Kotak foto transkrip bawaan: 3 x 4 cm, rapat kanan ke blok tanda tangan (celah 8 mm). */
    public const TRANSKRIP_BAWAAN = ['lebar' => 30, 'tinggi' => 40, 'x' => 0, 'y' => 0];
    public const TRANSKRIP_BATAS = ['lebar' => [20, 45], 'tinggi' => [25, 60], 'x' => [-70, 6], 'y' => [-3, 30]];
    // Baris tanda tangan transkrip: kolom TTD 42% lebar isi (A4 180 mm → 75,6 mm), jarak dari catatan di atasnya 10pt.
    private const TRANSKRIP_TTD = 0.42;
    private const TRANSKRIP_CELAH = 8.0;
    private const TRANSKRIP_JARAK_ATAS = 3.5;

    /** Foto di transkrip nilai: setting `transkrip_foto` ('1' / '0') per sekolah, bawaan mati. */
    public static function tampilDiTranskrip($sekolah_id): bool
    {
        return get_setting('transkrip_foto', $sekolah_id) === '1';
    }

    /** Batas geser kiri transkrip (dihitung dari kertas A4 yang tersempit, jadi aman juga untuk F4). */
    public static function batasTranskrip(float $lebar): array
    {
        $batas = self::TRANSKRIP_BATAS;
        $ruangKiri = self::COVER_ISI * (1 - self::TRANSKRIP_TTD) - self::TRANSKRIP_CELAH - $lebar - 2;
        $batas['x'][0] = max($batas['x'][0], -floor($ruangKiri));
        return $batas;
    }

    /** Ukuran & geser kotak foto transkrip sekolah ini (setting `transkrip_foto_atur`, JSON mm). */
    public static function aturTranskrip($sekolah_id): array
    {
        $isi = json_decode((string) get_setting('transkrip_foto_atur', $sekolah_id), true);
        return self::rapikanTranskrip(is_array($isi) ? $isi : []);
    }

    public static function rapikanTranskrip(array $isi): array
    {
        return self::rapikan($isi, self::TRANSKRIP_BAWAAN, self::TRANSKRIP_BATAS, [self::class, 'batasTranskrip']);
    }

    /**
     * Angka siap pakai untuk baris foto + TTD di cetak/transkrip_nilai, atau null bila foto dimatikan.
     * Tabel: kolom kosong | kolom foto (rata kanan) | kolom TTD 42%. Seperti cover, geser dibuat dengan lebar kolom &
     * padding (mPDF mengabaikan margin negatif); geser ke atas memperkecil jarak baris, TTD diberi padding agar tetap.
     *
     * @param  float  $isi  lebar isi halaman (mm): A4 180, F4 185
     */
    public static function tataTranskrip($sekolah_id, float $isi = 180.0): ?array
    {
        if (!self::tampilDiTranskrip($sekolah_id)) {
            return null;
        }
        $c = self::aturTranskrip($sekolah_id);
        $celah = self::TRANSKRIP_CELAH - $c['x'];
        $kolomFoto = $c['lebar'] + $celah + 1; // +1 mm kelonggaran garis kotak (lihat tataCover)
        $naik = max(0, -$c['y']);
        $persen = fn ($mm) => round($mm / $isi * 100, 3);
        return [
            'lebar' => $c['lebar'],
            'tinggi' => $c['tinggi'],
            'jarak_atas' => self::TRANSKRIP_JARAK_ATAS - $naik,
            'kiri' => $persen($isi * (1 - self::TRANSKRIP_TTD) - $kolomFoto),
            'kolom_foto' => $persen($kolomFoto),
            'ttd' => self::TRANSKRIP_TTD * 100,
            'celah' => $celah,
            'foto_atas' => max(0, $c['y']),
            'ttd_atas' => $naik,
            'label' => str_replace('.', ',', ($c['lebar'] / 10) . ' x ' . ($c['tinggi'] / 10)),
        ];
    }

    /** Bulatkan ke 0,5 mm & paksa masuk batas; batas geser x bergantung lebar ($batasFn). */
    private static function rapikan(array $isi, array $bawaan, array $batasUkuran, callable $batasFn): array
    {
        $hasil = [];
        foreach (['lebar', 'tinggi'] as $k) {
            $v = is_numeric($isi[$k] ?? null) ? round($isi[$k] * 2) / 2 : $bawaan[$k];
            $hasil[$k] = min(max($v, $batasUkuran[$k][0]), $batasUkuran[$k][1]);
        }
        $batas = $batasFn($hasil['lebar']);
        foreach (['x', 'y'] as $k) {
            $v = is_numeric($isi[$k] ?? null) ? round($isi[$k] * 2) / 2 : $bawaan[$k];
            $hasil[$k] = min(max($v, $batas[$k][0]), $batas[$k][1]);
        }
        return $hasil;
    }

    public static function tampilDiRapor($sekolah_id): bool
    {
        return get_setting('foto_rapor', $sekolah_id) === '1';
    }

    /** Path absolut foto untuk mPDF, atau null bila siswa belum punya foto / berkasnya hilang. */
    public static function pathCetak(?PesertaDidik $pd): ?string
    {
        $foto = $pd?->getRawOriginal('photo');
        if (!$foto) {
            return null;
        }
        $path = Storage::disk('public')->path($foto);
        return is_file($path) ? $path : null;
    }

    /** Simpan isi gambar (bita) sebagai foto siswa. Mengembalikan path relatif disk public, atau null bila bukan gambar. */
    public function simpan(PesertaDidik $pd, string $isi): ?string
    {
        $jpeg = $this->olah($isi);
        if ($jpeg === null) {
            return null;
        }
        $disk = Storage::disk('public');
        $awalan = 'profile-photos/pd-' . $pd->peserta_didik_id . '-';
        $baru = $awalan . substr(md5($jpeg), 0, 10) . '.jpg';
        $disk->put($baru, $jpeg);
        foreach ($disk->files('profile-photos') as $lama) {
            if ($lama !== $baru && str_starts_with($lama, $awalan)) {
                $disk->delete($lama);
            }
        }
        $pd->photo = $baru;
        $pd->save();
        User::where('peserta_didik_id', $pd->peserta_didik_id)->update(['profile_photo_path' => $baru]);
        return $baru;
    }

    /**
     * Proses ZIP berisi foto bernama NISN/NIS.
     *
     * @param  \Illuminate\Support\Collection<int, PesertaDidik>  $siswa  siswa aktif yang boleh dicocokkan
     * @return array{tersimpan:int, tidak_cocok:array<int,string>, bukan_gambar:array<int,string>, ganda:array<int,string>, dilewati:int}
     */
    public function prosesZip(string $pathZip, $siswa): array
    {
        $hasil = ['tersimpan' => 0, 'tidak_cocok' => [], 'bukan_gambar' => [], 'ganda' => [], 'dilewati' => 0];
        $peta = [];
        foreach ($siswa as $pd) {
            foreach ([$pd->nisn, $pd->no_induk] as $kode) {
                $kode = $this->kode($kode);
                if ($kode !== '') {
                    // NIS yang sama dengan NISN siswa lain (jarang) → dua siswa, tak bisa dipastikan (false).
                    $lain = isset($peta[$kode]) && ($peta[$kode] === false || $peta[$kode]->peserta_didik_id !== $pd->peserta_didik_id);
                    $peta[$kode] = $lain ? false : $pd;
                }
            }
        }
        $zip = new ZipArchive();
        if ($zip->open($pathZip) !== true) {
            throw new \RuntimeException('Berkas ZIP tidak bisa dibuka.');
        }
        $sudah = [];
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nama = (string) $zip->getNameIndex($i);
                $dasar = basename(str_replace('\\', '/', $nama));
                // Lewati folder, berkas tersembunyi macOS (__MACOSX/._x.jpg) & Windows (Thumbs.db).
                if ($dasar === '' || str_ends_with($nama, '/') || str_starts_with($dasar, '.') || str_contains($nama, '__MACOSX')) {
                    continue;
                }
                $ekstensi = strtolower(pathinfo($dasar, PATHINFO_EXTENSION));
                if (!in_array($ekstensi, self::EKSTENSI, true)) {
                    if (strtolower($dasar) !== 'thumbs.db') {
                        $hasil['bukan_gambar'][] = $dasar;
                    }
                    continue;
                }
                if ($hasil['tersimpan'] + count($hasil['tidak_cocok']) + count($hasil['bukan_gambar']) >= self::MAKS_BERKAS) {
                    $hasil['dilewati']++;
                    continue;
                }
                $kode = $this->kode(pathinfo($dasar, PATHINFO_FILENAME));
                $pd = $peta[$kode] ?? null;
                if (!$pd) {
                    $hasil['tidak_cocok'][] = $dasar;
                    continue;
                }
                if (isset($sudah[$pd->peserta_didik_id])) {
                    $hasil['ganda'][] = $dasar;
                    continue;
                }
                $stat = $zip->statIndex($i);
                if (($stat['size'] ?? 0) > 15 * 1024 * 1024) {
                    $hasil['bukan_gambar'][] = $dasar . ' (terlalu besar)';
                    continue;
                }
                $isi = $zip->getFromIndex($i);
                if ($isi === false || $this->simpan($pd, $isi) === null) {
                    $hasil['bukan_gambar'][] = $dasar;
                    continue;
                }
                $sudah[$pd->peserta_didik_id] = true;
                $hasil['tersimpan']++;
            }
        } finally {
            $zip->close();
        }
        return $hasil;
    }

    /** NISN/NIS dari nama berkas: spasi & pemisah dibuang, mis. "0081 234 567" → "0081234567". */
    private function kode($teks): string
    {
        return strtoupper(preg_replace('/[\s.\-_\/]+/', '', trim((string) $teks)));
    }

    /** Potong tengah 3:4 + perkecil + JPEG. Null bila isi bukan gambar yang bisa dibaca GD. */
    private function olah(string $isi): ?string
    {
        $info = @getimagesizefromstring($isi);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            return null;
        }
        $img = @imagecreatefromstring($isi);
        if (!$img) {
            return null;
        }
        try {
            $img = $this->putarSesuaiExif($img, $isi, $info[2]);
            $w = imagesx($img);
            $h = imagesy($img);
            // Ambil bagian tengah ber-rasio 3:4.
            if ($w * 4 > $h * 3) {
                $pw = (int) round($h * 3 / 4);
                $ph = $h;
            } else {
                $pw = $w;
                $ph = (int) round($w * 4 / 3);
            }
            $x = (int) floor(($w - $pw) / 2);
            $y = (int) floor(($h - $ph) / 2);
            $lebar = min(self::LEBAR, $pw);
            $tinggi = (int) round($lebar * 4 / 3);
            $hasil = imagecreatetruecolor($lebar, $tinggi);
            imagefill($hasil, 0, 0, imagecolorallocate($hasil, 255, 255, 255)); // PNG transparan → latar putih
            imagecopyresampled($hasil, $img, 0, 0, $x, $y, $lebar, $tinggi, $pw, $ph);
            ob_start();
            imagejpeg($hasil, null, 85);
            $jpeg = ob_get_clean();
            imagedestroy($hasil);
            return $jpeg ?: null;
        } catch (\Throwable $e) {
            Log::warning('FotoSiswa: gagal mengolah gambar', ['error' => $e->getMessage()]);
            return null;
        } finally {
            imagedestroy($img);
        }
    }

    /** Foto HP sering tersimpan miring dengan penanda EXIF Orientation. */
    private function putarSesuaiExif($img, string $isi, int $jenis)
    {
        if ($jenis !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($isi));
        $sudut = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
        if (!$sudut) {
            return $img;
        }
        $putar = imagerotate($img, $sudut, 0);
        if ($putar) {
            imagedestroy($img);
            return $putar;
        }
        return $img;
    }
}
