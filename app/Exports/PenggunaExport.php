<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * Excel daftar pengguna (PTK / Peserta Didik) dari Pengaturan → Akses Pengguna → Unduh Pengguna.
 * Baris 1–3 judul, baris 5 kepala tabel, data mulai baris 6. Semua sel teks kecuali kolom No, agar NISN/NIS/NUPTK
 * yang diawali nol tidak berubah jadi angka. Data disiapkan SettingController::unduh_pengguna.
 *
 * @param array<int, array{label:string, lebar:int}> $kolom
 * @param array<int, array<int, string|int|null>> $baris  satu baris = nilai per kolom (tanpa No)
 * @param string $namaSheet nama sheet (PenggunaWorkbook: satu sheet per rombel)
 * @param int|null $kolomPassword indeks kolom (0-based, tanpa No) berisi password → huruf monospace
 */
class PenggunaExport extends DefaultValueBinder implements FromArray, WithEvents, WithTitle, WithCustomValueBinder
{
    private const BARIS_KEPALA = 5;

    public function __construct(
        private readonly string $judul,
        private readonly string $subjudul,
        private readonly array $kolom,
        private readonly array $baris,
        private readonly string $catatan,
        private readonly ?int $kolomPassword = null,
        private readonly ?string $ringkasan = null,
        private readonly string $namaSheet = 'Pengguna',
    ) {}

    public function array(): array
    {
        $isi = [
            [$this->judul],
            [$this->subjudul],
            ['Diunduh ' . now()->locale('id')->translatedFormat('j F Y, H:i') . ' · ' . ($this->ringkasan ?? count($this->baris) . ' pengguna')],
            [''],
            array_merge(['No'], array_column($this->kolom, 'label')),
        ];
        foreach ($this->baris as $i => $nilai) {
            $isi[] = array_merge([$i + 1], $nilai);
        }
        $isi[] = [''];
        $isi[] = [$this->catatan];
        return $isi;
    }

    public function title(): string
    {
        // Nama sheet Excel: maks 31 huruf, tanpa : \ / ? * [ ]
        $nama = trim(str_replace([':', '\\', '/', '?', '*', '[', ']'], '-', $this->namaSheet));
        return mb_substr($nama !== '' ? $nama : 'Pengguna', 0, 31);
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if (is_int($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);
            return true;
        }
        $cell->setValueExplicit($value === null ? '' : (string) $value, DataType::TYPE_STRING);
        return true;
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event) {
            $sheet = $event->sheet->getDelegate();
            $jumlahKolom = count($this->kolom) + 1;
            $akhir = chr(ord('A') + $jumlahKolom - 1);
            $kepala = self::BARIS_KEPALA;
            $barisAkhir = $kepala + max(count($this->baris), 1);

            $sheet->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
            foreach ([1, 2, 3] as $r) {
                $sheet->mergeCells("A{$r}:{$akhir}{$r}");
            }
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('2F2B3D');
            $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11)->getColor()->setRGB('4B4658');
            $sheet->getStyle('A3')->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('808390');
            $sheet->getRowDimension(1)->setRowHeight(22);

            // Kepala tabel
            $sheet->getStyle("A{$kepala}:{$akhir}{$kepala}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '7367F0']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getRowDimension($kepala)->setRowHeight(22);

            // Badan tabel: garis tipis, rata tengah vertikal, baris belang
            $sheet->getStyle("A{$kepala}:{$akhir}{$barisAkhir}")->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D0CFD6']]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);
            for ($r = $kepala + 1; $r <= $barisAkhir; $r++) {
                if (($r - $kepala) % 2 === 0) {
                    $sheet->getStyle("A{$r}:{$akhir}{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F4F3FE');
                }
            }
            $sheet->getStyle('A' . ($kepala + 1) . ":A{$barisAkhir}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            // Lebar kolom
            $sheet->getColumnDimension('A')->setWidth(5);
            foreach ($this->kolom as $i => $k) {
                $sheet->getColumnDimension(chr(ord('B') + $i))->setWidth($k['lebar']);
            }

            // Kolom password: huruf monospace & tebal agar l/1/O/0 mudah dibedakan
            if ($this->kolomPassword !== null) {
                $huruf = chr(ord('B') + $this->kolomPassword);
                $sheet->getStyle($huruf . ($kepala + 1) . ":{$huruf}{$barisAkhir}")->getFont()->setName('Consolas')->setBold(true)->getColor()->setRGB('28C76F');
            }

            // Catatan kaki
            $barisCatatan = $barisAkhir + 2;
            $sheet->mergeCells("A{$barisCatatan}:{$akhir}{$barisCatatan}");
            $sheet->getStyle("A{$barisCatatan}")->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('808390');
            $sheet->getStyle("A{$barisCatatan}")->getAlignment()->setWrapText(true);
            $sheet->getRowDimension($barisCatatan)->setRowHeight(30);

            // Kemudahan pakai & cetak
            $sheet->freezePane('A' . ($kepala + 1));
            $sheet->setAutoFilter("A{$kepala}:{$akhir}{$barisAkhir}");
            $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)
                ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd($kepala, $kepala);
            $sheet->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.5);
            $sheet->setSelectedCell('A1');
        }];
    }
}
