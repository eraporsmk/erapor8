<?php

namespace App\Exports;

use App\Services\TranskripNilai;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Excel Transkrip Nilai (satu siswa / satu kelas) — untuk diolah sekolah sendiri:
 *  - sheet "Transkrip": satu baris per siswa per mapel, nilai berupa ANGKA (bisa dirumus);
 *  - sheet "Rekap": jumlah & rata-rata per siswa.
 * Rata-rata dibulatkan sesuai setelan admin (0 atau 2 desimal), sama dengan PDF.
 */
class TranskripNilaiExport implements WithMultipleSheets
{
    public function __construct(
        private readonly TranskripNilai $transkrip,
        private readonly array $pesertaDidikIds,
        private readonly string $sekolahId,
        private readonly string $judul,
    ) {}

    public function sheets(): array
    {
        $data = $this->transkrip->untukSiswa($this->pesertaDidikIds, $this->sekolahId);
        $kop = $this->transkrip->identitasSekolah($this->sekolahId);
        // Kolom semester gabungan semua siswa (mis. ada siswa program 4 tahun) — urut tingkat lalu semester.
        $kolom = collect($data)->flatMap(fn ($t) => $t['kolom'])->unique('kunci')
            ->sortBy(fn ($k) => sprintf('%02d-%d', (int) explode('-', $k['kunci'])[0], $k['semester']))->values()->all();
        $params = [
            'data' => $data,
            'kolom' => $kolom,
            'judul' => $this->judul,
            'sekolah' => $kop['sekolah'],
            'desimal' => $kop['desimal'],
        ];

        return [
            new TranskripNilaiSheet('Transkrip', 'laporan.transkrip_nilai', $params),
            new TranskripNilaiSheet('Rekap', 'laporan.transkrip_nilai_rekap', $params),
        ];
    }
}
