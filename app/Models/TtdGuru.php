<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Scan tanda tangan guru + ukuran/posisi cetak (lihat migrasi create_ttd_guru_table). */
class TtdGuru extends Model
{
    use HasUuids;
    protected $table = 'ttd_guru';
    protected $primaryKey = 'ttd_guru_id';
    protected $guarded = [];
    protected $casts = [
        'lebar_px' => 'integer',
        'tinggi_px' => 'integer',
        'tinggi' => 'float',
        'geser_x' => 'float',
        'geser_y' => 'float',
    ];

    public function guru()
    {
        return $this->belongsTo(Ptk::class, 'guru_id', 'guru_id');
    }
}
