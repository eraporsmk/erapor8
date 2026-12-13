<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Services\BackupDatabase;

class Restore extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:restore';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'PERHATIAN: ganti SELURUH database dengan isi backup TERAKHIR (data sekarang hilang), lalu app:update';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        //DB::select("DROP SCHEMA IF EXISTS ref CASCADE");
        //DB::select("DROP SCHEMA IF EXISTS dapodik CASCADE");
        //DB::select("DROP SCHEMA IF EXISTS public CASCADE");
        //DB::select("CREATE SCHEMA public");
        //$this->call('migrate:refresh');
        //$this->call('migrate:reset');
        //$this->call('backup:restore');
        $terakhir = collect(glob(app(BackupDatabase::class)->folder().DIRECTORY_SEPARATOR.'*.zip') ?: [])->sort()->last();
        if (!$terakhir) {
            $this->error('Tidak ada berkas backup di '.app(BackupDatabase::class)->folder());
            return self::FAILURE;
        }
        $this->warn('PERHATIAN: SELURUH database sekarang akan DIGANTI dengan isi backup:');
        $this->warn('  '.$terakhir.' ('.date('d-m-Y H:i', filemtime($terakhir)).')');
        $this->warn('Data yang dibuat SETELAH backup itu akan hilang.');
        if (!$this->confirm('Lanjutkan restore?', false)) {
            $this->info('Restore dibatalkan, database tidak diubah.');
            return self::SUCCESS;
        }
        $options = [
            '--backup' => 'latest',
            '--no-interaction' => TRUE,
            '--reset' => TRUE
        ];
        $this->call('backup:restore', $options);
        // Data baru saja dipulihkan DARI berkas backup, jadi tidak perlu dibackup lagi sebelum update.
        $this->call('app:update', ['--db-lewat' => true]);
    }
}
