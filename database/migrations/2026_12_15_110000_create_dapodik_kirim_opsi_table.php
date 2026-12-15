<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opsi Kirim Nilai ke Dapodik per rombongan belajar. kirim_deskripsi: deskripsi capaian kompetensi (CP) ikut dikirim
 * sebagai ket_kognitif atau tidak. Rombel tanpa baris di sini = aktif (bawaan).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('dapodik_kirim_opsi')) {
            Schema::create('dapodik_kirim_opsi', function (Blueprint $table) {
                $table->uuid('rombongan_belajar_id')->primary();
                $table->uuid('sekolah_id')->index();
                $table->boolean('kirim_deskripsi')->default(true);
                $table->timestamp('updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dapodik_kirim_opsi');
    }
};
