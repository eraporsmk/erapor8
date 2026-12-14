<?php

namespace App\Services;

use App\Models\Pembelajaran;
use Illuminate\Support\Collection;

/**
 * Pembelajaran yang nilainya masuk rapor, dipakai Kesiapan Rapor dan Analisis Nilai supaya hitungannya sama:
 * pembelajaran rapor = kelompok_id & no_urut terisi; mapel induk yang punya sub-mapel diwakili sub-mapelnya,
 * karena nilainya berasal dari sub-mapel.
 */
class PembelajaranRapor
{
    public static function daftar(string $sekolahId, string $semesterId, Collection|array $rombelIds): Collection
    {
        $pembelajaran = Pembelajaran::with([
            'mata_pelajaran' => fn ($q) => $q->select('mata_pelajaran_id', 'nama'),
            'guru' => fn ($q) => $q->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang'),
            'pengajar' => fn ($q) => $q->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang'),
        ])->where('sekolah_id', $sekolahId)->where('semester_id', $semesterId)
            ->whereIn('rombongan_belajar_id', $rombelIds)->whereNull('deleted_at')
            ->orderBy('no_urut')->orderBy('mata_pelajaran_id')
            ->get(['pembelajaran_id', 'rombongan_belajar_id', 'guru_id', 'guru_pengajar_id', 'mata_pelajaran_id',
                'nama_mata_pelajaran', 'kelompok_id', 'no_urut', 'induk_pembelajaran_id', 'kkm']);
        $rapor = $pembelajaran->filter(fn ($p) => $p->kelompok_id !== null && $p->no_urut !== null);
        $punyaAnak = $pembelajaran->whereNotNull('induk_pembelajaran_id')->pluck('induk_pembelajaran_id')->flip();

        return $rapor->reject(fn ($p) => isset($punyaAnak[$p->pembelajaran_id]))
            ->concat($pembelajaran->filter(fn ($p) => $p->induk_pembelajaran_id && $rapor->contains('pembelajaran_id', $p->induk_pembelajaran_id)))
            ->unique('pembelajaran_id')
            ->values();
    }

    /** Nama guru yang tampil: guru pengajar bila ada, selain itu guru mapel. */
    public static function guru($p): string
    {
        return ($p->pengajar ?? $p->guru)?->nama_lengkap ?? '(belum ada guru)';
    }
}
