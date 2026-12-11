<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Template impor nilai Transkrip satu kolom (mis. Kelas XI Semester 1) untuk satu rombel.
 * Baris 3 (tersembunyi): A = "TRANSKRIP|<kunci>", D.. = mata_pelajaran_id. Kolom A (tersembunyi) = peserta_didik_id.
 * Dibaca kembali oleh TranskripNilai::imporTemplate — jangan ubah tata letaknya tanpa mengubah keduanya.
 */
class TranskripTemplateExport extends DefaultValueBinder implements FromArray, WithTitle, WithEvents, WithCustomValueBinder
{
    public function __construct(
        private readonly array $data,
        private readonly string $kunci,
        private readonly string $judul,
    ) {}

    public function array(): array
    {
        $mapel = $this->data['mapel'];
        $baris = [
            [$this->judul],
            ['Isi/ubah nilai 0–100. Sel KOSONG = transkrip memakai nilai rapor e-Rapor. Nilai rapor tidak berubah. Jangan menambah/menghapus kolom atau baris.'],
            array_merge(['TRANSKRIP|' . $this->kunci, '', ''], array_column($mapel, 'mata_pelajaran_id')),
            array_merge(['ID', 'NISN', 'Nama'], array_column($mapel, 'nama')),
        ];
        foreach ($this->data['siswa'] as $s) {
            $isi = [$s['peserta_didik_id'], (string) $s['nisn'], strtoupper($s['nama'])];
            foreach ($mapel as $m) {
                $isi[] = $s['nilai'][$m['mata_pelajaran_id']] ?? null;
            }
            $baris[] = $isi;
        }
        return $baris;
    }

    public function title(): string
    {
        return 'Nilai';
    }

    /** ID & NISN tetap teks (UUID / nol di depan). */
    public function bindValue(Cell $cell, $value)
    {
        if (in_array($cell->getColumn(), ['A', 'B'], true) && $cell->getRow() >= 4 && $value !== null) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);
            return true;
        }
        return parent::bindValue($cell, $value);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $akhir = Coordinate::stringFromColumnIndex(3 + count($this->data['mapel']));
                $sheet->getColumnDimension('A')->setVisible(false);
                $sheet->getRowDimension(3)->setVisible(false);
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(9);
                $sheet->getStyle("A4:{$akhir}4")->getFont()->setBold(true);
                $sheet->getStyle("A4:{$akhir}4")->getAlignment()->setWrapText(true)->setVertical('center');
                $sheet->getStyle("A4:{$akhir}4")->getFill()->setFillType('solid')->getStartColor()->setRGB('E7EEF7');
                $sheet->getRowDimension(4)->setRowHeight(48);
                $sheet->getColumnDimension('B')->setWidth(14);
                $sheet->getColumnDimension('C')->setWidth(34);
                for ($i = 4; $i <= 3 + count($this->data['mapel']); $i++) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(13);
                }
                $sheet->freezePane('D5');
            },
        ];
    }
}
