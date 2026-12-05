<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;

/**
 * Impor Nilai Akhir format NISN (mis. Excel "e-Rapor v8" dari budutwj).
 *
 * Berbeda dari templat asli e-Rapor (kolom PD_ID & TP_ID tersembunyi), format ini cukup
 * punya SATU baris judul yang memuat kolom "NISN" dan "NILAI AKHIR" di posisi mana pun;
 * baris-baris di atasnya (judul, nama kelas, dsb.) diabaikan. Siswa dicocokkan lewat NISN
 * di rombel yang dipilih di halaman. Templat asli (ada kolom PD_ID) TIDAK lewat sini.
 *
 * Kelas ini hanya membaca isi berkas mulai baris 1; penyimpanan ada di
 * PenilaianController::simpan_nilai_nisn().
 */
class NilaiAkhirNisnImport implements ToCollection, WithCalculatedFormulas
{
    use Importable;

    public function collection(Collection $rows)
    {
        return $rows;
    }

    /**
     * Cari baris judul format NISN.
     *
     * @return array{baris:int, nisn:int, nilai:int}|null  indeks 0-based; null = bukan format NISN
     *         (termasuk templat asli e-Rapor yang punya kolom PD_ID — tetap diproses cara lama).
     */
    public static function cariJudul(Collection $rows): ?array
    {
        foreach ($rows as $i => $row) {
            $sel = collect($row)->map(fn ($v) => strtoupper(trim((string) $v)));
            if ($sel->contains('PD_ID')) {
                return null;
            }
            $nisn  = $sel->search('NISN', true);
            $nilai = $sel->search('NILAI AKHIR', true);
            if ($nisn !== false && $nilai !== false) {
                return ['baris' => $i, 'nisn' => $nisn, 'nilai' => $nilai];
            }
        }

        return null;
    }

    /**
     * NISN dirapikan ke 10 digit: Excel sering membuang angka 0 di depan (0102028512 → 102028512)
     * kalau sel tidak bertipe teks. NULL bila kosong / bukan angka.
     */
    public static function rapikanNisn($nisn): ?string
    {
        $angka = preg_replace('/\D/', '', (string) $nisn);
        if ($angka === '' || (int) $angka === 0) {
            return null;
        }

        return str_pad($angka, 10, '0', STR_PAD_LEFT);
    }
}
