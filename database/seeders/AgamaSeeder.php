<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\KosongkanTabelAman;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use File;

class AgamaSeeder extends Seeder
{
    use KosongkanTabelAman;

    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $this->kosongkanTabel('ref.agama');
		$json = File::get('database/data/ref_agama.json');
		$data = json_decode($json);
        foreach($data as $obj){
			DB::table('ref.agama')->insert([
				'agama_id' 	=> $obj->id,
				'nama' 		=> $obj->nama,
				'created_at'	=> $obj->created_at,
				'updated_at' 	=> $obj->updated_at,
				'deleted_at'	=> $obj->deleted_at,
				'last_sync'	=> date('Y-m-d H:i:s'),
			]);
    	}
    }
}
