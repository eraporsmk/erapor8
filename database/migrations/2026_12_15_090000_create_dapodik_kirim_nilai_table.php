<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan nilai rapor yang SUDAH dikirim ke Web Service Dapodik (halaman Sinkronisasi → Kirim Nilai ke Dapodik).
 * Satu baris per (mata evaluasi, anggota rombel): nilai yang dikirim & waktunya. Dibandingkan dengan nilai_akhir
 * sekarang untuk tahu nilai mana yang baru / berubah sejak terakhir dikirim, sehingga tombol menjadi "Kirim Ulang".
 * Tanpa FK keras: matev & anggota rombel bisa diganti oleh generate matev / sinkron Dapodik; catatan yatim tidak
 * mengganggu (hanya dicocokkan lewat join).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dapodik_kirim_nilai', function (Blueprint $table) {
            $table->uuid('dapodik_kirim_nilai_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('semester_id', 5);
            $table->uuid('rombongan_belajar_id')->index();
            $table->uuid('pembelajaran_id');
            $table->uuid('id_evaluasi');
            $table->uuid('anggota_rombel_id');
            $table->uuid('nilai_akhir_id');
            $table->integer('nilai');
            $table->timestamp('dikirim_at');
            $table->unique(['id_evaluasi', 'anggota_rombel_id']);
            $table->index(['sekolah_id', 'semester_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dapodik_kirim_nilai');
    }
};
