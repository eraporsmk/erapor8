<?php

namespace App\Http\Controllers;

use App\Models\RombonganBelajar;
use App\Models\Semester;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Throwable;

/**
 * Wali Kelas → Ketidakhadiran: unduh template Excel berisi siswa rombelnya, isi, lalu unggah.
 * Unggahan TIDAK langsung disimpan: angkanya dikembalikan ke halaman untuk diperiksa, lalu disimpan lewat tombol
 * Simpan seperti biasa (WalasController::simpan_ketidakhadiran, aturan angka 0–366 sama).
 * Rombel ditentukan dari akun yang login (guru_id pengguna), bukan dari isian permintaan.
 * Siswa dicocokkan lewat kolom ID (tersembunyi), lalu NISN, lalu nama, sehingga baris yang diurutkan ulang atau
 * ditempel dari rekap absensi lain tetap cocok.
 */
class KetidakhadiranExcelController extends Controller
{
    private const KOLOM = ['ID', 'No', 'NISN', 'Nama Peserta Didik', 'Sakit', 'Izin', 'Tanpa Keterangan'];
    private const BARIS_JUDUL = 4;

    /** GET api/walas/ketidakhadiran/template?semester_id= */
    public function template()
    {
        [$rombel, $siswa] = $this->rombelDanSiswa();
        if (!$rombel) {
            return response()->json(['message' => 'Anda bukan wali kelas rombel reguler di semester ini.'], 403);
        }

        $buku = new Spreadsheet();
        $lembar = $buku->getActiveSheet()->setTitle('Ketidakhadiran');
        $lembar->setCellValue('A1', 'Ketidakhadiran '.$rombel->nama.' — '.$this->semester()->nama);
        $lembar->setCellValue('A2', 'Isi kolom Sakit, Izin, Tanpa Keterangan dengan angka 0–366 (kosong = 0). Jangan mengubah kolom ID dan NISN. '
            .'Setelah diunggah, angka masuk ke tabel dulu; periksa lalu tekan Simpan.');
        $lembar->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $lembar->getStyle('A2')->getFont()->setItalic(true)->setSize(9);
        foreach (self::KOLOM as $i => $judul) {
            $lembar->setCellValue([$i + 1, self::BARIS_JUDUL], $judul);
        }
        $akhir = Coordinate::stringFromColumnIndex(count(self::KOLOM));
        $lembar->getStyle('A'.self::BARIS_JUDUL.':'.$akhir.self::BARIS_JUDUL)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8E7FD']],
        ]);
        $baris = self::BARIS_JUDUL + 1;
        foreach ($siswa as $i => $s) {
            $lembar->setCellValue([1, $baris], $s->anggota_rombel_id);
            $lembar->setCellValue([2, $baris], $i + 1);
            $lembar->setCellValueExplicit([3, $baris], (string) $s->nisn, DataType::TYPE_STRING); // NISN berawalan 0
            $lembar->setCellValue([4, $baris], $s->nama);
            $lembar->setCellValue([5, $baris], (int) $s->sakit);
            $lembar->setCellValue([6, $baris], (int) $s->izin);
            $lembar->setCellValue([7, $baris], (int) $s->alpa);
            $baris++;
        }
        $lembar->getColumnDimension('A')->setVisible(false);
        foreach (['B' => 5, 'C' => 14, 'D' => 36, 'E' => 9, 'F' => 9, 'G' => 18] as $kolom => $lebar) {
            $lembar->getColumnDimension($kolom)->setWidth($lebar);
        }
        $lembar->freezePane('A'.(self::BARIS_JUDUL + 1));

        $nama = 'ketidakhadiran-'.preg_replace('/[^\w\-]+/', '-', $rombel->nama).'.xlsx';
        $tulis = IOFactory::createWriter($buku, 'Xlsx');

        return response()->streamDownload(fn () => $tulis->save('php://output'), $nama, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * POST api/walas/ketidakhadiran/impor (berkas) — membaca Excel, TIDAK menyimpan.
     * Jawaban: isi {anggota_rombel_id: {sakit, izin, alpa}}, masalah [{baris, nama, alasan}], jumlah baris dibaca.
     */
    public function impor()
    {
        [$rombel, $siswa] = $this->rombelDanSiswa();
        if (!$rombel) {
            return response()->json(['message' => 'Anda bukan wali kelas rombel reguler di semester ini.'], 403);
        }
        request()->validate(
            ['berkas' => 'required|file|max:5120|mimes:xlsx,xls,csv,txt'],
            ['berkas.required' => 'Pilih berkas Excel dulu.', 'berkas.mimes' => 'Berkas harus Excel (.xlsx / .xls) atau CSV.',
                'berkas.max' => 'Berkas terlalu besar (maksimal 5 MB).']
        );
        if (!in_array(strtolower(request()->file('berkas')->getClientOriginalExtension()), ['xlsx', 'xls', 'csv'], true)) {
            return response()->json(['message' => 'Berkas harus Excel (.xlsx / .xls) atau CSV.'], 422);
        }
        try {
            $baris = IOFactory::load(request()->file('berkas')->getRealPath())->getActiveSheet()
                ->toArray(null, true, false, false);
        } catch (Throwable $e) {
            return response()->json(['message' => 'Berkas tidak bisa dibaca sebagai Excel. Gunakan template dari tombol Unduh Template.'], 422);
        }

        // Cari baris judul: baris pertama yang punya kolom Sakit, Izin, dan Tanpa Keterangan (atau S / I / A).
        $kolom = null;
        foreach (array_slice($baris, 0, 15, true) as $i => $isi) {
            $judul = array_map(fn ($v) => mb_strtolower(trim((string) $v)), $isi);
            $cari = fn (array $nama) => collect($judul)->search(fn ($j) => in_array($j, $nama, true));
            $calon = [
                'baris' => $i,
                'id' => $cari(['id']),
                'nisn' => $cari(['nisn']),
                'nama' => $cari(['nama peserta didik', 'nama', 'nama siswa', 'nama lengkap']),
                'sakit' => $cari(['sakit', 's']),
                'izin' => $cari(['izin', 'i']),
                'alpa' => $cari(['tanpa keterangan', 'alpa', 'alpha', 'alfa', 'a']),
            ];
            if ($calon['sakit'] !== false && $calon['izin'] !== false && $calon['alpa'] !== false) {
                $kolom = $calon;
                break;
            }
        }
        if (!$kolom || ($kolom['id'] === false && $kolom['nisn'] === false && $kolom['nama'] === false)) {
            return response()->json(['message' => 'Kolom tidak dikenali. Harus ada kolom Sakit, Izin, Tanpa Keterangan, dan NISN atau Nama. Gunakan template dari tombol Unduh Template.'], 422);
        }

        $perId = $siswa->keyBy('anggota_rombel_id');
        $perNisn = $siswa->filter(fn ($s) => trim((string) $s->nisn) !== '')->keyBy(fn ($s) => trim((string) $s->nisn));
        $normal = fn ($n) => preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $n)));
        $perNama = $siswa->groupBy(fn ($s) => $normal($s->nama))->filter(fn ($g) => $g->count() === 1)->map->first();
        $ambil = fn ($isi, $k) => $kolom[$k] === false ? null : ($isi[$kolom[$k]] ?? null);
        $angka = function ($v) {
            if ($v === null || trim((string) $v) === '') {
                return 0;
            }
            return is_numeric($v) && $v >= 0 && $v <= 366 ? (int) round((float) $v) : null;
        };

        $hasil = [];
        $masalah = [];
        $dibaca = 0;
        foreach (array_slice($baris, $kolom['baris'] + 1, null, true) as $i => $isi) {
            $id = trim((string) $ambil($isi, 'id'));
            $nisn = trim((string) $ambil($isi, 'nisn'));
            $nama = trim((string) $ambil($isi, 'nama'));
            $nilai = [$ambil($isi, 'sakit'), $ambil($isi, 'izin'), $ambil($isi, 'alpa')];
            if ($id === '' && $nisn === '' && $nama === '' && implode('', array_map('strval', $nilai)) === '') {
                continue; // baris kosong
            }
            $dibaca++;
            $nomor = $i + 1; // nomor baris di Excel
            $s = ($id !== '' ? $perId[$id] ?? null : null)
                ?? ($nisn !== '' ? $perNisn[$nisn] ?? null : null)
                ?? ($nama !== '' ? $perNama[$normal($nama)] ?? null : null);
            if (!$s) {
                $masalah[] = ['baris' => $nomor, 'nama' => $nama ?: $nisn, 'alasan' => 'tidak ditemukan di rombel '.$rombel->nama];
                continue;
            }
            [$sakit, $izin, $alpa] = array_map($angka, $nilai);
            if ($sakit === null || $izin === null || $alpa === null) {
                $masalah[] = ['baris' => $nomor, 'nama' => $s->nama, 'alasan' => 'isian bukan angka 0–366'];
                continue;
            }
            if (isset($hasil[$s->anggota_rombel_id])) {
                $masalah[] = ['baris' => $nomor, 'nama' => $s->nama, 'alasan' => 'siswa muncul lebih dari sekali; baris ini dilewati'];
                continue;
            }
            $hasil[$s->anggota_rombel_id] = compact('sakit', 'izin', 'alpa');
        }

        return response()->json([
            'rombel' => $rombel->nama,
            'isi' => (object) $hasil,
            'masalah' => $masalah,
            'dibaca' => $dibaca,
            'siswa' => $siswa->count(),
        ]);
    }

    private function semester(): Semester
    {
        return Semester::find(request()->semester_id) ?? Semester::where('periode_aktif', 1)->orderByDesc('semester_id')->firstOrFail();
    }

    /**
     * Rombel reguler yang wali kelasnya pengguna ini (semua, sama dengan halaman Ketidakhadiran) dan siswanya (urut nama)
     * beserta absensi tersimpan. Mengembalikan [objek {nama}, koleksi siswa] atau [null, kosong].
     */
    private function rombelDanSiswa(): array
    {
        $guruId = request()->user()?->guru_id;
        $rombel = $guruId ? RombonganBelajar::where('guru_id', $guruId)->where('semester_id', $this->semester()->semester_id)
            ->where('jenis_rombel', 1)->whereNull('deleted_at')->orderBy('nama')->get(['rombongan_belajar_id', 'nama']) : collect();
        if ($rombel->isEmpty()) {
            return [null, collect()];
        }
        $ids = $rombel->pluck('rombongan_belajar_id')->all();
        $siswa = collect(DB::select("select a.anggota_rombel_id, pd.nisn, pd.nama,
                coalesce(x.sakit, 0) as sakit, coalesce(x.izin, 0) as izin, coalesce(x.alpa, 0) as alpa
            from anggota_rombel a
            join peserta_didik pd on pd.peserta_didik_id = a.peserta_didik_id and pd.deleted_at is null
            left join (select distinct on (anggota_rombel_id) anggota_rombel_id, sakit, izin, alpa from absensi
                where deleted_at is null
                order by anggota_rombel_id, updated_at desc nulls last) x on x.anggota_rombel_id = a.anggota_rombel_id
            where a.deleted_at is null and a.rombongan_belajar_id in (".implode(',', array_fill(0, count($ids), '?')).")
            order by lower(pd.nama)", $ids));

        return [(object) ['nama' => $rombel->pluck('nama')->implode(', ')], $siswa];
    }
}
