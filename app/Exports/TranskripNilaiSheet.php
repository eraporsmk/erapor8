<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/** Satu sheet Excel Transkrip Nilai. Kolom B (NISN) & C (NIS) selalu teks agar nol di depan tidak hilang. */
class TranskripNilaiSheet extends DefaultValueBinder implements FromView, WithTitle, ShouldAutoSize, WithCustomValueBinder
{
    public function __construct(
        private readonly string $nama,
        private readonly string $view,
        private readonly array $params,
    ) {}

    public function view(): View
    {
        return view($this->view, $this->params);
    }

    public function title(): string
    {
        return $this->nama;
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if (in_array($cell->getColumn(), ['B', 'C'], true) && $value !== null && $value !== '') {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);
            return true;
        }
        return parent::bindValue($cell, $value);
    }
}
