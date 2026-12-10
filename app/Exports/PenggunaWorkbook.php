<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Satu berkas Excel berisi beberapa sheet PenggunaExport — dipakai Unduh Akun PD "Semua Rombel"
 * (satu sheet per rombel, nama sheet = nama rombel).
 */
class PenggunaWorkbook implements WithMultipleSheets
{
    /** @param array<int, PenggunaExport> $lembar */
    public function __construct(private readonly array $lembar) {}

    public function sheets(): array
    {
        return $this->lembar;
    }
}
