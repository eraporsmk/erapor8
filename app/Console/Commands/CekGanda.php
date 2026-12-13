<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\Semester;

/**
 * Laporan data dobel hasil sinkron Dapodik (HANYA MEMBACA, tidak mengubah apa pun).
 *
 * Sinkron kini menggabungkan data yang sama dengan ID baru dari Dapodik (lihat sinkron_ganti_id di functions.php),
 * tetapi data yang sudah terlanjur dobel sebelum perbaikan itu, atau kasus yang tidak pasti (siswa di dua kelas,
 * mapel sama dengan guru berbeda), perlu diperiksa admin. Perintah ini menampilkannya.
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

        $total += $this->laporan('Rombel ganda (nama, tingkat & jenis sama)', ['Rombel', 'Tingkat', 'Jenis', 'Jumlah'], "
            select min(r.nama) as rombel, r.tingkat, r.jenis_rombel, count(*) as jumlah
            from rombongan_belajar r
            where r.deleted_at is null and r.semester_id = ?
            group by r.sekolah_id, r.jenis_rombel, r.tingkat, lower(trim(r.nama))
            having count(*) > 1
            order by 1", [$semester_id]);

        $total += $this->laporan('Siswa ganda di rombel yang sama', ['Rombel', 'Siswa', 'Jumlah'], "
            select r.nama as rombel, pd.nama as siswa, count(*) as jumlah
            from anggota_rombel ar
            join rombongan_belajar r on r.rombongan_belajar_id = ar.rombongan_belajar_id
            join peserta_didik pd on pd.peserta_didik_id = ar.peserta_didik_id
            where ar.deleted_at is null and r.deleted_at is null and r.semester_id = ?
            group by ar.rombongan_belajar_id, ar.peserta_didik_id, r.nama, pd.nama
            having count(*) > 1
            order by 1, 2", [$semester_id]);

        $total += $this->laporan('Siswa di lebih dari satu kelas reguler (pindah kelas / salah input di Dapodik?)', ['Siswa', 'Kelas'], "
            select pd.nama as siswa, string_agg(distinct r.nama, ', ') as kelas
            from anggota_rombel ar
            join rombongan_belajar r on r.rombongan_belajar_id = ar.rombongan_belajar_id
            join peserta_didik pd on pd.peserta_didik_id = ar.peserta_didik_id
            where ar.deleted_at is null and r.deleted_at is null and r.jenis_rombel = 1 and r.semester_id = ?
            group by ar.peserta_didik_id, pd.nama
            having count(distinct ar.rombongan_belajar_id) > 1
            order by 1", [$semester_id]);

        $total += $this->laporan('Mapel ganda di rombel yang sama (guru berbeda bisa jadi team teaching)', ['Rombel', 'Mapel', 'Guru', 'Jumlah'], "
            select r.nama as rombel, min(p.nama_mata_pelajaran) as mapel,
                   string_agg(coalesce(g.nama, '-'), ', ') as guru, count(*) as jumlah
            from pembelajaran p
            join rombongan_belajar r on r.rombongan_belajar_id = p.rombongan_belajar_id
            left join guru g on g.guru_id = p.guru_id
            where p.deleted_at is null and r.deleted_at is null and r.semester_id = ?
            group by p.rombongan_belajar_id, p.mata_pelajaran_id, p.induk_pembelajaran_id, r.nama
            having count(*) > 1
            order by 1, 2", [$semester_id]);

        $total += $this->laporan('Ekskul ganda (nama sama)', ['Ekskul', 'Jumlah'], "
            select min(e.nama_ekskul) as ekskul, count(*) as jumlah
            from ekstrakurikuler e
            where e.deleted_at is null and e.semester_id = ?
            group by e.sekolah_id, lower(trim(e.nama_ekskul))
            having count(*) > 1
            order by 1", [$semester_id]);

        $this->newLine();
        if ($total === 0) {
            $this->info('Tidak ada data dobel. ✓');
        } else {
            $this->warn("Ditemukan {$total} kelompok data dobel. Periksa & rapikan di Dapodik/e-Rapor, lalu sinkron ulang.");
        }
        return self::SUCCESS;
    }

    private function laporan(string $judul, array $kolom, string $sql, array $binding): int
    {
        $baris = array_map(fn ($r) => array_values((array) $r), DB::select($sql, $binding));
        $this->newLine();
        $this->line('<comment>' . $judul . '</comment>: ' . (count($baris) ?: 'tidak ada'));
        if ($baris) {
            $this->table($kolom, array_slice($baris, 0, 100));
            if (count($baris) > 100) {
                $this->line('... dan ' . (count($baris) - 100) . ' lainnya');
            }
        }
        return count($baris);
    }
}
