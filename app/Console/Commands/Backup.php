<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;

class Backup extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:backup';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backup database ke storage/app/private (tampil di Pengaturan > Backup/Restore). Diminta email admin';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $email = $this->ask('Email Administrator:');
        if($email){
            $user = User::where('email', $email)->first();
            if($user){
                $this->info('Membackup database, mohon tunggu ...');
                try {
                    $hasil = app(\App\Services\BackupDatabase::class)->jalankan();
                    foreach ($hasil['catatan'] as $catatan) {
                        $this->comment($catatan);
                    }
                    $this->info('Backup selesai ('.number_format($hasil['ukuran'] / 1048576, 1, ',', '.').' MB, lewat '.$hasil['jalur'].'):');
                    $this->line($hasil['berkas']);
                } catch (\Throwable $e) {
                    $this->error('Backup gagal:');
                    $this->line($e->getMessage());
                    return self::FAILURE;
                }
            } else {
                $this->error('Email tidak ditemukan!');
                $this->call('app:backup');
            }
        } else {
            $this->error('Email admin tidak boleh kosong!');
            $this->call('app:backup');
        }
    }
}
