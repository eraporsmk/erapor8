<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sidik (md5) deskripsi capaian kompetensi yang ikut dikirim sebagai ket_kognitif. Dibandingkan dengan deskripsi
 * sekarang supaya perubahan deskripsi juga membuat tombol menjadi "Kirim Ulang". NULL = dikirim tanpa deskripsi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('dapodik_kirim_nilai', 'deskripsi_md5')) {
            Schema::table('dapodik_kirim_nilai', function (Blueprint $table) {
                $table->string('deskripsi_md5', 32)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('dapodik_kirim_nilai', 'deskripsi_md5')) {
            Schema::table('dapodik_kirim_nilai', function (Blueprint $table) {
                $table->dropColumn('deskripsi_md5');
            });
        }
    }
};
