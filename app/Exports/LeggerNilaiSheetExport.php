<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithTitle;

class LeggerNilaiSheetExport extends LeggerNilaiKurmerExport implements WithTitle
{
    protected $sheet_name;

    public function __construct(array $data)
    {
        $this->query($data);
        $this->sheet_name = $data['sheet_name'];
    }
    public function title(): string
    {
        // Excel sheet name max 31 chars, hapus karakter invalid: / \ ? * [ ] :
        return substr(preg_replace('/[\/\\\\\?\*\[\]:]/', '', $this->sheet_name), 0, 31);
    }
}
