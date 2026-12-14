<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\TahunAjaran;
use App\Models\Semester;

/**
 * Menyiapkan tahun ajaran & semester lalu menetapkan semester aktif menurut tanggal hari ini.
 *
 * Tahun ajaran berjalan Juli s.d. Juni: Ganjil = Juli–Desember, Genap = Januari–Juni tahun berikutnya.
 * Tahun ajaran yang bisa dipilih di login & Pengaturan Umum (periode_aktif = 1) = tahun ajaran berjalan + 3 tahun
 * sebelumnya, supaya data tahun-tahun lalu tetap bisa dibuka.
 *
 * Dulu: hanya membuat tahun ajaran tahun kalender berjalan dengan Ganjil mulai 1 April, sehingga Januari–Maret tidak
 * ada semester aktif sama sekali dan April–Juni yang aktif malah Ganjil tahun ajaran berikutnya.
 */
class UpdateSmt extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:update-smt';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Menyiapkan tahun ajaran & semester, lalu menetapkan semester aktif sesuai tanggal';

    /** Jumlah tahun ajaran sebelum tahun berjalan yang tetap bisa dipilih. */
    private const TAHUN_SEBELUMNYA = 3;

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $hariIni = now();
        $tahunBerjalan = $hariIni->month >= 7 ? $hariIni->year : $hariIni->year - 1;
        $semesterAktif = $tahunBerjalan . ($hariIni->month >= 7 ? '1' : '2');

        // Tahun ajaran lalu ikut dibuat bila belum ada (mis. instalasi baru di semester Genap).
        foreach ([$tahunBerjalan - 1, $tahunBerjalan] as $tahun) {
            $this->simpanTahunAjaran($tahun);
        }

        Semester::where('semester_id', '<>', $semesterAktif)->where('periode_aktif', '<>', 0)->update(['periode_aktif' => 0]);
        Semester::where('semester_id', $semesterAktif)->update(['periode_aktif' => 1]);

        $bisaDipilih = [$tahunBerjalan - self::TAHUN_SEBELUMNYA, $tahunBerjalan];
        TahunAjaran::whereBetween('tahun_ajaran_id', $bisaDipilih)->update(['periode_aktif' => 1]);
        TahunAjaran::whereNotBetween('tahun_ajaran_id', $bisaDipilih)->update(['periode_aktif' => 0]);

        $this->info('Semester aktif: ' . Semester::find($semesterAktif)?->nama);
        return self::SUCCESS;
    }

    private function simpanTahunAjaran(int $tahun): void
    {
        $berikutnya = $tahun + 1;
        TahunAjaran::updateOrCreate(
            ['tahun_ajaran_id' => $tahun],
            [
                'nama' => "{$tahun}/{$berikutnya}",
                'tanggal_mulai' => "{$tahun}-07-01",
                'tanggal_selesai' => "{$berikutnya}-06-30",
                'periode_aktif' => 0, // nilai akhir ditetapkan di handle()
                'last_sync' => now(),
            ]
        );
        $semester = [
            ['semester' => 1, 'nama' => 'Ganjil', 'mulai' => "{$tahun}-07-01", 'selesai' => "{$tahun}-12-31"],
            ['semester' => 2, 'nama' => 'Genap', 'mulai' => "{$berikutnya}-01-01", 'selesai' => "{$berikutnya}-06-30"],
        ];
        foreach ($semester as $s) {
            Semester::updateOrCreate(
                ['semester_id' => $tahun . $s['semester']],
                [
                    'tahun_ajaran_id' => $tahun,
                    'nama' => "{$tahun}/{$berikutnya} {$s['nama']}",
                    'semester' => $s['semester'],
                    'tanggal_mulai' => $s['mulai'],
                    'tanggal_selesai' => $s['selesai'],
                    'periode_aktif' => 0, // nilai akhir ditetapkan di handle()
                    'last_sync' => now(),
                ]
            );
        }
    }
}
