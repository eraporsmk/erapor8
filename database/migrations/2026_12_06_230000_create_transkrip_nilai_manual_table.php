<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nilai isian Admin untuk Transkrip Nilai (menu Transkrip Nilai), TERPISAH dari nilai rapor (nilai_akhir).
 * Dipakai bila nilai rapor suatu semester tidak ada di e-Rapor (mis. rapor semester itu tidak dikerjakan di
 * aplikasi ini) atau perlu dikoreksi khusus untuk transkrip. Nilai rapor TIDAK diubah.
 * - tingkat + semester : kolom transkrip (mis. 11 + 1 = Kelas XI Semester 1)
 * - nilai              : nilai yang dipakai transkrip; menimpa nilai rapor pada sel yang sama
 * - nama_mata_pelajaran, kelompok_id, no_urut : salinan saat disimpan, agar baris tetap tampil walau
 *   pembelajarannya kelak dihapus
 * Satu baris per siswa × mapel × tingkat × semester. Dihapus bila admin mengosongkan sel / sama dengan nilai rapor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transkrip_nilai_manual', function (Blueprint $table) {
            $table->uuid('transkrip_nilai_manual_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('peserta_didik_id');
            $table->integer('mata_pelajaran_id');
            $table->string('nama_mata_pelajaran')->nullable();
            $table->integer('kelompok_id')->nullable();
            $table->integer('no_urut')->nullable();
            $table->smallInteger('tingkat');
            $table->smallInteger('semester');
            $table->decimal('nilai', 5, 2);
            $table->timestamps();
            $table->unique(['peserta_didik_id', 'mata_pelajaran_id', 'tingkat', 'semester'], 'transkrip_manual_unik');
            $table->index(['sekolah_id', 'peserta_didik_id'], 'transkrip_manual_siswa');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transkrip_nilai_manual');
    }
};
