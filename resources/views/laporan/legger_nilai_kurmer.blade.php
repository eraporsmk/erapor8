<table class="table" border="1">
    <tr>
        <td colspan="2">Sekolah</td>
        <td colspan="2">{{ $rombongan_belajar->sekolah->nama }}</td>
    </tr>
    <tr>
        <td colspan="2">NPSN</td>
        <td colspan="2">{{ $rombongan_belajar->sekolah->npsn }}</td>
    </tr>
    <tr>
        <td colspan="2">Kelas</td>
        <td colspan="2">{{ $rombongan_belajar->nama }}</td>
    </tr>
    <tr>
        <td colspan="2">Tahun Pelajaran</td>
        <td colspan="2">{{ $tahun_ajaran }}</td>
    </tr>
    <tr>
        <td colspan="2"></td>
        <td colspan="2"></td>
    </tr>
</table>
<table class="table" border="1">
    <thead>
        <tr>
            <th>No</th>
            <th>NAMA PESERTA DIDIK</th>
            <th>NISN</th>
            @foreach ($all_pembelajaran as $pembelajaran)
                <th>{{ $pembelajaran->nama_mata_pelajaran }}</th>
            @endforeach
            <th>S</th>
            <th>I</th>
            <th>A</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($data_siswa as $siswa)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $siswa->nama }}</td>
                <td>{{ $siswa->nisn }}</td>
                @foreach ($all_pembelajaran as $pembelajaran)
                    <?php
                    $anggotaId = $anggotaPerRombel[$pembelajaran->rombongan_belajar_id]->get($siswa->peserta_didik_id);
                    $nilai = null;
                    if ($anggotaId !== null) {
                        $relasi = $merdeka ? $pembelajaran->nilai_akhir_kurmer() : $pembelajaran->nilai_akhir_pengetahuan();
                        $nilai = $relasi->where('anggota_rombel_id', $anggotaId)->first();
                    }
                    ?>
                    <td>{{ $nilai ? $nilai->nilai : '-' }}</td>
                @endforeach
                <td>{{ $siswa->anggota_rombel->absensi ? $siswa->anggota_rombel->absensi->sakit : '-' }}</td>
                <td>{{ $siswa->anggota_rombel->absensi ? $siswa->anggota_rombel->absensi->izin : '-' }}</td>
                <td>{{ $siswa->anggota_rombel->absensi ? $siswa->anggota_rombel->absensi->alpa : '-' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

