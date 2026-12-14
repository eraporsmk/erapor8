<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\KosongkanTabelAman;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\TeknikPenilaian;

class TeknikSeeder extends Seeder
{
    use KosongkanTabelAman;

    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
		$this->kosongkanTabel('teknik_penilaian');
        $insert_teknik = array(
				array(
					'kompetensi_id'	=> 1,
					'nama'			=> 'Tes Tertulis',
					'last_sync'		=> date('Y-m-d H:i:s'),
				),
				array(
					'kompetensi_id'	=> 1,
					'nama'			=> 'Tes Lisan',
					'last_sync'		=> date('Y-m-d H:i:s'),
				),
				array(
					'kompetensi_id'	=> 1,
					'nama'			=> 'Penugasan',
					'last_sync'		=> date('Y-m-d H:i:s'),
				),
				array(
					'kompetensi_id'	=> 2,
					'nama'			=> 'Portofolio',
					'last_sync'		=> date('Y-m-d H:i:s'),
				),
				array(
					'kompetensi_id'	=> 2,
					'nama'			=> 'Kinerja',
					'last_sync'		=> date('Y-m-d H:i:s'),
				),
				array(
					'kompetensi_id'	=> 2,
					'nama'			=> 'Proyek',
					'last_sync'		=> date('Y-m-d H:i:s'),
				),
			);
			foreach($insert_teknik as $teknik){
				TeknikPenilaian::create($teknik);
			}
    }
}
