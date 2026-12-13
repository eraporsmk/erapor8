<?php

namespace App\Imports;

use Illuminate\Support\Str;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToCollection;
use App\Models\TujuanPembelajaran;
use App\Models\TpMapel;
use App\Models\PesertaDidik;
use App\Models\Pembelajaran;

/**
 * Impor Template TP (unduhan.template_tp): judul di A1, data TP mulai baris 8 kolom B.
 *
 * Seluruh berkas DIPERIKSA DULU sebelum satu TP pun disimpan (semua atau tidak sama sekali).
 * Ditolak bila:
 *  - bukan Template Import TP (judul baris 1–7 tidak memuat "Tujuan Pembelajaran"), mis. lembar nilai;
 *  - ada isian TP yang hanya angka (NISN / nilai) atau sama dengan nama siswa di rombel pembelajaran.
 * Kasus 12-2026: guru mengimpor lembar nilai → 27–28 TP berisi NISN / nama siswa.
 */
class TemplateTp implements ToCollection
{
    private const BARIS_DATA = 8;

    public $pembelajaran_id;
    public $mata_pelajaran_id;
    public $id;
    public array $rombongan_belajar_id = [];
    /** jumlah TP yang tersimpan, untuk pesan berhasil */
    public int $jumlah = 0;

    public function __construct($pembelajaran_id, $mata_pelajaran_id, $id, $rombongan_belajar_id = [])
    {
        $this->pembelajaran_id = $pembelajaran_id;
        $this->mata_pelajaran_id = $mata_pelajaran_id;
        $this->id = $id;
        // Rombel diambil dari pembelajaran (pasti benar). Isian form TIDAK bisa dipercaya: halaman TP mengirim
        // rombongan_belajar_id[] per KARAKTER UUID (string di-loop), jadi dari form hanya UUID utuh yang dipakai.
        $this->rombongan_belajar_id = Pembelajaran::where('pembelajaran_id', $pembelajaran_id)
            ->pluck('rombongan_belajar_id')
            ->merge(array_filter((array) $rombongan_belajar_id, fn($v) => is_string($v) && Str::isUuid($v)))
            ->filter()->unique()->values()->all();
    }
    public function collection(Collection $collection)
    {
        $daftar = $this->periksa($collection);
        foreach($daftar as $deskripsi){
            $new_tp = TujuanPembelajaran::updateOrCreate(
                [
                    'kd_id' => Str::isUuid($this->id) ? $this->id : NULL,
                    'cp_id' => Str::isUuid($this->id) ? NULL : $this->id,
                    'deskripsi' => $deskripsi,
                ],
                [
                    'last_sync' => now(),
                ]
            );
            if($new_tp){
                TpMapel::updateOrCreate([
                    'tp_id' => $new_tp->tp_id,
                    'pembelajaran_id' => $this->pembelajaran_id,
                ]);
                $this->jumlah++;
            }
        }
    }

    /**
     * @return array<int, string> deskripsi TP siap simpan
     * @throws ValidationException
     */
    private function periksa(Collection $collection): array
    {
        $judul = $collection->take(self::BARIS_DATA - 1)->flatten()->filter()->implode(' ');
        if(!Str::contains(Str::lower($judul), 'tujuan pembelajaran')){
            $this->tolak('Berkas ini bukan Template Import Tujuan Pembelajaran (TP). Unduh template TP dari halaman ini, isi kolom "Tujuan Pembelajaran", lalu unggah lagi. Jangan mengunggah lembar nilai.');
        }
        $namaSiswa = $this->namaSiswa();
        $daftar = [];
        $salah = [];
        foreach($collection->slice(self::BARIS_DATA - 1) as $i => $tp){
            if(!isset($tp[1]) || trim((string) $tp[1]) === ''){
                continue;
            }
            $deskripsi = trim(mb_convert_encoding((string) $tp[1], 'UTF-8', 'UTF-8'));
            $baris = $i + 1;
            if(preg_match('/^[0-9\s.,\-\/]+$/', $deskripsi)){
                $salah[] = "baris {$baris} ({$deskripsi})";
            } elseif(isset($namaSiswa[$this->kunci($deskripsi)])){
                $salah[] = "baris {$baris} (nama siswa: {$deskripsi})";
            } else {
                $daftar[] = $deskripsi;
            }
        }
        if($salah){
            $contoh = implode(', ', array_slice($salah, 0, 3)).(count($salah) > 3 ? ', dst.' : '');
            $this->tolak(count($salah).' isian bukan Tujuan Pembelajaran: '.$contoh.'. Isi TP harus berupa kalimat tujuan pembelajaran, bukan NISN / nilai / nama siswa. Tidak ada data yang disimpan.');
        }
        if(!$daftar){
            $this->tolak('Template TP kosong. Isi kolom "Tujuan Pembelajaran" mulai baris '.self::BARIS_DATA.'.');
        }
        return $daftar;
    }

    /** @return array<string, true> nama siswa (huruf kecil) di rombel pembelajaran */
    private function namaSiswa(): array
    {
        if(!$this->rombongan_belajar_id){
            return [];
        }
        return PesertaDidik::query()
            ->whereHas('anggota_rombel', fn($q) => $q->whereIn('rombongan_belajar_id', $this->rombongan_belajar_id))
            ->pluck('nama')
            ->mapWithKeys(fn($nama) => [$this->kunci((string) $nama) => true])
            ->all();
    }

    private function kunci(string $teks): string
    {
        return Str::lower(preg_replace('/\s+/', ' ', trim($teks)));
    }

    private function tolak(string $pesan): void
    {
        throw ValidationException::withMessages(['template_excel' => $pesan]);
    }
}
