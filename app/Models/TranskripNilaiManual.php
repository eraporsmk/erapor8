<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Nilai isian Admin untuk Transkrip Nilai (menimpa/mengisi nilai rapor hanya di transkrip). */
class TranskripNilaiManual extends Model
{
    use HasUuids;

    protected $table = 'transkrip_nilai_manual';
    protected $primaryKey = 'transkrip_nilai_manual_id';
    protected $guarded = [];
    protected $casts = ['nilai' => 'float'];
}
