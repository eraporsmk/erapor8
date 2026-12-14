<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Daftar data dobel hasil sinkron Dapodik (HANYA MEMBACA).
 * Dipakai `php artisan sinkron:cek-ganda` dan Pengaturan → Kesehatan & Log → Data Ganda.
 */
class CekDataGanda
{
    /**
     * @return array<int, array{kunci: string, judul: string, keterangan: string, kolom: array, baris: array}>
     */
    public static function jalankan(string $semester_id): array
    {
        $hasil = [];
        foreach (self::daftar() as $kunci => [$judul, $keterangan, $kolom, $sql]) {
            $baris = array_map(fn ($r) => array_values((array) $r), DB::select($sql, [$semester_id]));
            $hasil[] = compact('kunci', 'judul', 'keterangan', 'kolom', 'baris');
        }
        return $hasil;
    }

    public static function jumlah(string $semester_id): int
    {
        return array_sum(array_map(fn ($k) => count($k['baris']), self::jalankan($semester_id)));
    }

    private static function daftar(): array
    {
        return [
            'rombel' => [
                'Rombel ganda',
                'Nama, tingkat & jenis rombel sama.',
                ['Rombel', 'Tingkat', 'Jenis', 'Jumlah'],
                "select min(r.nama) as rombel, r.tingkat,
                       case r.jenis_rombel when 1 then 'Reguler' when 16 then 'Mapel Pilihan' when 51 then 'Ekskul'
                            else r.jenis_rombel::text end as jenis,
                       count(*) as jumlah
                from rombongan_belajar r
                where r.deleted_at is null and r.semester_id = ?
                group by r.sekolah_id, r.jenis_rombel, r.tingkat, lower(trim(r.nama))
                having count(*) > 1
                order by 1",
            ],
            'siswa_rombel' => [
                'Siswa ganda di rombel yang sama',
                'Satu siswa tercatat lebih dari sekali di rombel yang sama.',
                ['Rombel', 'Siswa', 'Jumlah'],
                "select r.nama as rombel, pd.nama as siswa, count(*) as jumlah
                from anggota_rombel ar
                join rombongan_belajar r on r.rombongan_belajar_id = ar.rombongan_belajar_id
                join peserta_didik pd on pd.peserta_didik_id = ar.peserta_didik_id
                where ar.deleted_at is null and r.deleted_at is null and r.semester_id = ?
                group by ar.rombongan_belajar_id, ar.peserta_didik_id, r.nama, pd.nama
                having count(*) > 1
                order by 1, 2",
            ],
            'siswa_kelas' => [
                'Siswa di lebih dari satu kelas reguler',
                'Biasanya pindah kelas atau salah input di Dapodik.',
                ['Siswa', 'Kelas'],
                "select pd.nama as siswa, string_agg(distinct r.nama, ', ') as kelas
                from anggota_rombel ar
                join rombongan_belajar r on r.rombongan_belajar_id = ar.rombongan_belajar_id
                join peserta_didik pd on pd.peserta_didik_id = ar.peserta_didik_id
                where ar.deleted_at is null and r.deleted_at is null and r.jenis_rombel = 1 and r.semester_id = ?
                group by ar.peserta_didik_id, pd.nama
                having count(distinct ar.rombongan_belajar_id) > 1
                order by 1",
            ],
            'mapel' => [
                'Mapel ganda di rombel yang sama',
                'Guru berbeda bisa jadi memang team teaching.',
                ['Rombel', 'Mapel', 'Guru', 'Jumlah'],
                "select r.nama as rombel, min(p.nama_mata_pelajaran) as mapel,
                       string_agg(coalesce(g.nama, '-'), ', ') as guru, count(*) as jumlah
                from pembelajaran p
                join rombongan_belajar r on r.rombongan_belajar_id = p.rombongan_belajar_id
                left join guru g on g.guru_id = p.guru_id
                where p.deleted_at is null and r.deleted_at is null and r.semester_id = ?
                group by p.rombongan_belajar_id, p.mata_pelajaran_id, p.induk_pembelajaran_id, r.nama
                having count(*) > 1
                order by 1, 2",
            ],
            'ekskul' => [
                'Ekskul ganda',
                'Nama ekstrakurikuler sama.',
                ['Ekskul', 'Jumlah'],
                "select min(e.nama_ekskul) as ekskul, count(*) as jumlah
                from ekstrakurikuler e
                where e.deleted_at is null and e.semester_id = ?
                group by e.sekolah_id, lower(trim(e.nama_ekskul))
                having count(*) > 1
                order by 1",
            ],
        ];
    }
}
