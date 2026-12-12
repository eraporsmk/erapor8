<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class TeknikPenilaian extends Model
{
    use SoftDeletes, HasUuids;
    protected $table = 'teknik_penilaian';
	protected $primaryKey = 'teknik_penilaian_id';
	protected $guarded = [];

    /**
     * Ensure default sumatif assessment types (kompetensi_id = 4) exist and are not soft-deleted.
     */
    public static function ensureSumatifDefaults(): void
    {
        static::onlyTrashed()->where('kompetensi_id', 4)->restore();

        foreach (['Sumatif Lingkup Materi', 'Sumatif Akhir Semester'] as $nama) {
            static::firstOrCreate(
                [
                    'kompetensi_id' => 4,
                    'nama' => $nama,
                ],
                [
                    'bobot' => null,
                    'last_sync' => now(),
                ]
            );
        }
    }
}
