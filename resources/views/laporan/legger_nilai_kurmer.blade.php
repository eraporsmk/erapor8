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
            <th>TOTAL NILAI</th>
            <th>PERINGKAT</th>
            <th>S</th>
            <th>I</th>
            <th>A</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($baris as $item)
            {{-- Warna ditaruh per sel: pembaca HTML PhpSpreadsheet hanya membaca style di td/th, bukan di tr. --}}
            <tr>
                <td style="{{ $item['gaya'] }}">{{ $loop->iteration }}</td>
                <td style="{{ $item['gaya'] }}">{{ $item['nama'] }}</td>
                <td style="{{ $item['gaya'] }}">{{ $item['nisn'] }}</td>
                @foreach ($item['nilai'] as $nilai)
                    <td style="{{ $item['gaya'] }}">{{ $nilai }}</td>
                @endforeach
                <td style="{{ $item['gaya'] }}">{{ $item['total'] ?? '-' }}</td>
                <td style="{{ $item['gaya'] }}">{{ $item['peringkat'] ?? '-' }}</td>
                <td style="{{ $item['gaya'] }}">{{ $item['sakit'] }}</td>
                <td style="{{ $item['gaya'] }}">{{ $item['izin'] }}</td>
                <td style="{{ $item['gaya'] }}">{{ $item['alpa'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<table class="table">
    <tr>
        <td colspan="3"></td>
    </tr>
    <tr>
        <td colspan="3">Keterangan peringkat (berdasarkan total nilai):</td>
    </tr>
    <tr>
        @foreach ($warna_peringkat as $peringkat => $warna)
            <td style="background-color: {{ $warna }}">Peringkat {{ $peringkat }}</td>
        @endforeach
    </tr>
</table>
