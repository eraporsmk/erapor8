<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scan tanda tangan guru (dipakai di blok "Wali Kelas" pada rapor) beserta ukuran & posisinya.
 * Satu baris per guru, berlaku untuk semua semester sampai diganti — jadi hasil cetak selalu sama.
 * - berkas              : PNG latar transparan hasil olahan (disk public, folder ttd-guru/)
 * - lebar_px, tinggi_px : ukuran piksel berkas, untuk menghitung lebar cetak dari tinggi (rasio)
 * - tinggi              : tinggi tanda tangan saat dicetak (mm), bawaan 18
 * - geser_x             : geser kanan (+) / kiri (-) dari posisi bawaan (mm)
 * - geser_y             : geser bawah (+) / atas (-) dari posisi bawaan (mm)
 * Diisi guru sendiri (menu Wali Kelas → Tanda Tangan) atau Admin (Pengaturan → Tanda Tangan Wali Kelas).
 * guru_id = guru.guru_id (tanpa FK keras: data guru diganti/dihapus oleh sinkron Dapodik).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ttd_guru', function (Blueprint $table) {
            $table->uuid('ttd_guru_id')->primary();
            $table->uuid('guru_id')->unique();
            $table->uuid('sekolah_id')->index();
            $table->string('berkas');
            $table->integer('lebar_px');
            $table->integer('tinggi_px');
            $table->decimal('tinggi', 4, 1)->default(18);
            $table->decimal('geser_x', 4, 1)->default(0);
            $table->decimal('geser_y', 4, 1)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ttd_guru');
    }
};
