<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\BackupDatabase;

/**
 * Restore dari backup TERAKHIR (menurut waktu berkas). Dulu memakai `backup:restore --backup=latest`, yang memilih
 * berkas terakhir menurut URUTAN ABJAD: berkas unggahan bernama acak selalu "terakhir", sehingga backup yang lebih baru
 * tidak pernah dipakai — dan restore-nya tanpa rollback. Kini diteruskan ke app:restore-backup (periksa berkas, backup
 * dulu, satu transaksi).
 */
class Restore extends Command
{
    protected $signature = 'app:restore';

    protected $description = 'PERHATIAN: ganti SELURUH database dengan isi backup TERAKHIR (menurut waktu), lewat app:restore-backup (backup dulu, gagal = dibatalkan)';

    public function handle(BackupDatabase $backup)
    {
        $terakhir = $backup->daftar()[0] ?? null;
        if (!$terakhir) {
            $this->error('Tidak ada berkas backup di '.$backup->folder());
            return self::FAILURE;
        }
        $this->warn('Backup terakhir: '.$terakhir['nama'].' ('.date('d-m-Y H:i', $terakhir['waktu']).', '.$terakhir['asal'].')');
        $this->line('Untuk memilih berkas lain: php artisan app:restore-backup');

        return $this->call('app:restore-backup', ['berkas' => $terakhir['nama']]);
    }
}
