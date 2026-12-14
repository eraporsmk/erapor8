<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Galat restore database yang bisa dibaca admin: apa yang terjadi, keadaan database, apa yang bisa dilakukan, dan
 * detail teknis (untuk dilaporkan ke pengembang / teknisi).
 */
class RestoreGagal extends RuntimeException
{
    /**
     * @param string   $judul       ringkas, mis. "Versi PostgreSQL server terlalu lama"
     * @param string   $penjelasan  apa yang terjadi, bahasa sehari-hari
     * @param string[] $saran       langkah yang bisa dilakukan
     * @param string   $teknis      pesan asli (SQLSTATE dll)
     * @param bool     $berubah     true bila isi database sudah berubah (hanya setelah restore tersimpan)
     */
    public function __construct(
        public string $judul,
        public string $penjelasan,
        public array $saran = [],
        public string $teknis = '',
        public bool $berubah = false,
        ?Throwable $sebelumnya = null,
    ) {
        parent::__construct($judul.': '.$penjelasan.($teknis !== '' ? "\nDetail: ".$teknis : ''), 0, $sebelumnya);
    }

    /** Bentuk untuk berkas status / JSON. */
    public function keArray(): array
    {
        return [
            'judul' => $this->judul,
            'penjelasan' => $this->penjelasan,
            'saran' => array_values($this->saran),
            'teknis' => $this->teknis,
            'berubah' => $this->berubah,
        ];
    }
}
