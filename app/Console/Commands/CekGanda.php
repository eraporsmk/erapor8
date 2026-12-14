<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Semester;
use App\Services\CekDataGanda;

/**
 * Laporan data dobel hasil sinkron Dapodik (HANYA MEMBACA, tidak mengubah apa pun).
 *
 * Sinkron kini menggabungkan data yang sama dengan ID baru dari Dapodik (lihat sinkron_ganti_id di functions.php),
 * tetapi data yang sudah terlanjur dobel sebelum perbaikan itu, atau kasus yang tidak pasti (siswa di dua kelas,
 * mapel sama dengan guru berbeda), perlu diperiksa admin. Perintah ini menampilkannya.
 * Versi web: Pengaturan → Kesehatan & Log → Data Ganda (logika sama, App\Services\CekDataGanda).
 */
class CekGanda extends Command
{
    protected $signature = 'sinkron:cek-ganda {--semester= : semester_id, mis. 20261 (bawaan: semester aktif)}';

    protected $description = 'Menampilkan data dobel hasil sinkron Dapodik (hanya membaca)';

    public function handle()
    {
        $semester_id = $this->option('semester') ?: Semester::where('periode_aktif', 1)->value('semester_id');
        if (!$semester_id) {
            $this->error('Semester aktif tidak ditemukan. Pakai --semester=20261');
            return self::FAILURE;
        }
        $this->info('Cek data dobel semester ' . (Semester::find($semester_id)?->nama ?? $semester_id) . ' (hanya membaca)');
        $total = 0;
        foreach (CekDataGanda::jalankan($semester_id) as $kelompok) {
            $baris = $kelompok['baris'];
            $total += count($baris);
            $this->newLine();
            $this->line('<comment>' . $kelompok['judul'] . ' (' . $kelompok['keterangan'] . ')</comment>: ' . (count($baris) ?: 'tidak ada'));
            if ($baris) {
                $this->table($kelompok['kolom'], array_slice($baris, 0, 100));
                if (count($baris) > 100) {
                    $this->line('... dan ' . (count($baris) - 100) . ' lainnya');
                }
            }
        }

        $this->newLine();
        if ($total === 0) {
            $this->info('Tidak ada data dobel. ✓');
        } else {
            $this->warn("Ditemukan {$total} kelompok data dobel. Periksa & rapikan di Dapodik/e-Rapor, lalu sinkron ulang.");
        }
        return self::SUCCESS;
    }
}
