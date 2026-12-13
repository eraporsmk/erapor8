<?php

namespace App\Services;

use App\Models\TtdGuru;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Tanda tangan wali kelas di rapor (blok "Wali Kelas" pada rapor_lampiran & rapor_catatan).
 *
 * Unggahan (foto/scan, latar apa pun) diolah jadi PNG latar transparan yang dipotong rapat ke goresan, jadi bawaannya
 * selalu "pas": tinggi 18 mm di tengah area tanda tangan. Guru/Admin bisa mengubah tinggi & menggeser; nilai disimpan
 * per guru (tabel ttd_guru) sehingga setiap cetak hasilnya sama.
 *
 * Area tanda tangan di rapor tingginya TETAP (AREA mm). Margin gambar dihitung supaya ukuran/geseran apa pun tidak
 * mengubah tata letak: margin bawah menutup sisa tinggi area, margin kanan menetralkan geser + lebar berlebih
 * (teruji mPDF 8.2: margin negatif pada <img> dihormati).
 */
class TandaTanganGuru
{
    const AREA = 20;          // mm, tinggi area tanda tangan di rapor
    const TINGGI_BAWAAN = 18; // mm
    const TINGGI_MIN = 8;
    const TINGGI_MAKS = 35;
    const GESER_X_MAKS = 40;  // mm, kiri/kanan
    const GESER_Y_MAKS = 20;  // mm, atas/bawah
    const LEBAR_ALIRAN = 35;  // mm, lebar gambar yang paling banyak "dihitung" tabel (agar kolom nama tak melebar)

    const SISI_OLAH = 1000;   // px, sisi terpanjang saat diolah (foto HP diperkecil dulu)
    const TINGGI_SIMPAN = 240; // px, tinggi PNG yang disimpan (cukup tajam untuk 35 mm)

    /** Batas & bawaan untuk halaman pengaturan. */
    public static function aturan(): array
    {
        return [
            'area' => self::AREA,
            'tinggi_bawaan' => self::TINGGI_BAWAAN,
            'tinggi_min' => self::TINGGI_MIN,
            'tinggi_maks' => self::TINGGI_MAKS,
            'geser_x_maks' => self::GESER_X_MAKS,
            'geser_y_maks' => self::GESER_Y_MAKS,
        ];
    }

    /** Data untuk halaman pengaturan (null = belum ada tanda tangan). */
    public function data(?TtdGuru $ttd): ?array
    {
        if (!$ttd) {
            return null;
        }
        return [
            'url' => '/storage/' . $ttd->berkas . '?v=' . $ttd->updated_at?->timestamp,
            'lebar_px' => $ttd->lebar_px,
            'tinggi_px' => $ttd->tinggi_px,
            'tinggi' => $ttd->tinggi,
            'geser_x' => $ttd->geser_x,
            'geser_y' => $ttd->geser_y,
        ];
    }

    /**
     * Simpan unggahan baru. Posisi kembali ke bawaan karena bentuk tanda tangan baru berbeda.
     * Mengembalikan null bila berkas bukan gambar atau goresan tidak terbaca.
     */
    public function simpan(string $guruId, string $sekolahId, string $isi): ?TtdGuru
    {
        $hasil = $this->olah($isi);
        if (!$hasil) {
            return null;
        }
        [$png, $lebar, $tinggi] = $hasil;
        $berkas = 'ttd-guru/' . $guruId . '-' . Str::random(8) . '.png';
        Storage::disk('public')->put($berkas, $png);
        $lama = TtdGuru::where('guru_id', $guruId)->first();
        if ($lama && $lama->berkas !== $berkas) {
            Storage::disk('public')->delete($lama->berkas);
        }
        return TtdGuru::updateOrCreate(
            ['guru_id' => $guruId],
            [
                'sekolah_id' => $sekolahId,
                'berkas' => $berkas,
                'lebar_px' => $lebar,
                'tinggi_px' => $tinggi,
                'tinggi' => self::TINGGI_BAWAAN,
                'geser_x' => 0,
                'geser_y' => 0,
            ]
        );
    }

    /** Simpan ukuran & posisi (dibatasi ke rentang yang aman). */
    public function setelan(TtdGuru $ttd, $tinggi, $geserX, $geserY): TtdGuru
    {
        $ttd->update([
            'tinggi' => $this->batas($tinggi, self::TINGGI_MIN, self::TINGGI_MAKS, self::TINGGI_BAWAAN),
            'geser_x' => $this->batas($geserX, -self::GESER_X_MAKS, self::GESER_X_MAKS, 0),
            'geser_y' => $this->batas($geserY, -self::GESER_Y_MAKS, self::GESER_Y_MAKS, 0),
        ]);
        return $ttd;
    }

    public function hapus(TtdGuru $ttd): void
    {
        Storage::disk('public')->delete($ttd->berkas);
        $ttd->delete();
    }

    /**
     * Untuk Blade cetak (partial cetak.ttd_wali_kelas): ['path' => berkas absolut, 'gaya' => style <img>],
     * atau null bila guru belum punya tanda tangan / Admin mematikan "Tampilkan TTD Wali Kelas di Rapor".
     */
    public function cetak(?string $guruId, ?string $sekolahId): ?array
    {
        if (!$guruId) {
            return null;
        }
        if ($sekolahId && get_setting('ttd_walas_rapor', $sekolahId) === '0') {
            return null;
        }
        $ttd = TtdGuru::where('guru_id', $guruId)->first();
        return $ttd ? $this->cetakDari($ttd) : null;
    }

    /** Sama dengan cetak() tanpa memeriksa togel sekolah (pratinjau). */
    public function cetakDari(TtdGuru $ttd): ?array
    {
        $path = Storage::disk('public')->path($ttd->berkas);
        if (!is_file($path) || $ttd->tinggi_px < 1) {
            return null;
        }
        $tinggi = (float) $ttd->tinggi;
        $lebar = round($tinggi * $ttd->lebar_px / $ttd->tinggi_px, 2);
        $atas = round((self::AREA - $tinggi) / 2 + (float) $ttd->geser_y, 2);
        $bawah = round(self::AREA - $atas - $tinggi, 2);
        $kiri = (float) $ttd->geser_x;
        $kanan = round(-($kiri + $lebar) + min($lebar, self::LEBAR_ALIRAN), 2);
        return [
            'path' => $path,
            'gaya' => "height:{$tinggi}mm; width:{$lebar}mm; margin:{$atas}mm {$kanan}mm {$bawah}mm {$kiri}mm;",
        ];
    }

    private function batas($nilai, float $min, float $maks, float $bawaan): float
    {
        if (!is_numeric($nilai)) {
            return $bawaan;
        }
        return round(max($min, min($maks, (float) $nilai)) * 2) / 2; // kelipatan 0,5 mm
    }

    /**
     * Foto/scan → [png, lebar, tinggi]: latar (kertas) jadi transparan, tinta dipertegas, dipotong rapat ke goresan.
     * Latar ditaksir dari kecerahan median (goresan hanya sebagian kecil gambar), jadi kertas agak abu (foto HP) pun aman.
     */
    private function olah(string $isi): ?array
    {
        try {
            $info = @getimagesizefromstring($isi);
            if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
                return null;
            }
            $asli = @imagecreatefromstring($isi);
            if (!$asli) {
                return null;
            }
            $asli = $this->putarSesuaiExif($asli, $isi, $info[2]);
            $img = $this->perkecil($asli, self::SISI_OLAH);
            $w = imagesx($img);
            $h = imagesy($img);

            // Kecerahan tiap piksel (piksel transparan dianggap kertas putih).
            $terang = [];
            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $c = imagecolorat($img, $x, $y);
                    $a = ($c >> 24) & 0x7F;
                    $terang[$y * $w + $x] = $a > 100 ? 255 : (int) (0.299 * (($c >> 16) & 0xFF) + 0.587 * (($c >> 8) & 0xFF) + 0.114 * ($c & 0xFF));
                }
            }
            $contoh = $terang;
            sort($contoh);
            $latar = $contoh[(int) (count($contoh) / 2)];
            unset($contoh);
            $ambangAtas = $latar - 20; // lebih terang dari ini = kertas (transparan penuh)
            $ambangBawah = max(0, $latar - 100); // lebih gelap dari ini = tinta (pekat penuh)
            $rentang = max(1, $ambangAtas - $ambangBawah);

            $hasil = imagecreatetruecolor($w, $h);
            imagealphablending($hasil, false);
            imagesavealpha($hasil, true);
            imagefill($hasil, 0, 0, imagecolorallocatealpha($hasil, 255, 255, 255, 127));
            $x1 = $w; $y1 = $h; $x2 = -1; $y2 = -1;
            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $l = $terang[$y * $w + $x];
                    if ($l >= $ambangAtas) {
                        continue;
                    }
                    $pekat = min(1, ($ambangAtas - $l) / $rentang);
                    $c = imagecolorat($img, $x, $y);
                    // Tinta dipergelap (foto HP sering membuat tinta abu-abu pucat).
                    $warna = imagecolorallocatealpha(
                        $hasil,
                        (int) ((($c >> 16) & 0xFF) * 0.5),
                        (int) ((($c >> 8) & 0xFF) * 0.5),
                        (int) (($c & 0xFF) * 0.5),
                        (int) round(127 * (1 - $pekat))
                    );
                    imagesetpixel($hasil, $x, $y, $warna);
                    if ($pekat >= 0.35) {
                        $x1 = min($x1, $x); $y1 = min($y1, $y); $x2 = max($x2, $x); $y2 = max($y2, $y);
                    }
                }
            }
            imagedestroy($img);
            if ($x2 - $x1 < 10 || $y2 - $y1 < 5) {
                imagedestroy($hasil);
                return null; // goresan tidak terbaca (gambar kosong / terlalu pucat)
            }
            $pad = 4;
            $x1 = max(0, $x1 - $pad); $y1 = max(0, $y1 - $pad);
            $x2 = min($w - 1, $x2 + $pad); $y2 = min($h - 1, $y2 + $pad);
            $pw = $x2 - $x1 + 1;
            $ph = $y2 - $y1 + 1;
            $tinggi = min(self::TINGGI_SIMPAN, $ph);
            $lebar = max(1, (int) round($pw * $tinggi / $ph));
            $akhir = imagecreatetruecolor($lebar, $tinggi);
            imagealphablending($akhir, false);
            imagesavealpha($akhir, true);
            imagefill($akhir, 0, 0, imagecolorallocatealpha($akhir, 255, 255, 255, 127));
            imagecopyresampled($akhir, $hasil, 0, 0, $x1, $y1, $lebar, $tinggi, $pw, $ph);
            imagedestroy($hasil);
            ob_start();
            imagepng($akhir, null, 9);
            $png = ob_get_clean();
            imagedestroy($akhir);
            return $png ? [$png, $lebar, $tinggi] : null;
        } catch (\Throwable $e) {
            Log::warning('TandaTanganGuru: gagal mengolah gambar', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /** Perkecil (bila perlu) ke sisi terpanjang $sisi, mempertahankan transparansi. */
    private function perkecil($img, int $sisi)
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $skala = min(1, $sisi / max($w, $h));
        $nw = max(1, (int) round($w * $skala));
        $nh = max(1, (int) round($h * $skala));
        $baru = imagecreatetruecolor($nw, $nh);
        imagealphablending($baru, false);
        imagesavealpha($baru, true);
        imagefill($baru, 0, 0, imagecolorallocatealpha($baru, 255, 255, 255, 127));
        imagecopyresampled($baru, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        return $baru;
    }

    /** Foto HP (JPEG) menyimpan arah putar di EXIF; GD tidak memutarnya sendiri. */
    private function putarSesuaiExif($img, string $isi, int $jenis)
    {
        if ($jenis !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($isi));
        $sudut = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($sudut === 0) {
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
