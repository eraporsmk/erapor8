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
 *   Kotak Pas Foto di cover rapor 20 x 27 mm, jadi foto dari HP (4–8 MB) tidak perlu disimpan utuh dan PDF tetap ringan.
 * - Nama berkas `profile-photos/pd-{peserta_didik_id}-{hash}.jpg`; foto lama siswa itu (pola nama sama) dihapus.
 * - Unggah ZIP: nama berkas = NISN atau NIS (kolom no_induk), mis. 0081234567.jpg. Dicocokkan hanya dengan siswa
 *   aktif sekolah itu di semester terpilih.
 * - Tampil/tidaknya foto di rapor: setting `foto_rapor` ('1' / '0') per sekolah, diatur Admin.
 */
class FotoSiswa
{
    public const LEBAR = 450;
    public const TINGGI = 600;
    public const MAKS_BERKAS = 400; // batas isi ZIP yang diproses sekali unggah
    private const EKSTENSI = ['jpg', 'jpeg', 'png'];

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
