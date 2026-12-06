{{-- Excel sheet "Rekap": jumlah & rata-rata transkrip per siswa (App\Exports\TranskripNilaiExport). --}}
<table>
    <tr><td colspan="9"><strong>REKAP {{ strtoupper($judul) }}</strong></td></tr>
    <tr><td colspan="9">{{ $sekolah?->nama }}</td></tr>
    <tr><td colspan="9"></td></tr>
    <tr>
        <th><strong>No</strong></th>
        <th><strong>NISN</strong></th>
        <th><strong>NIS</strong></th>
        <th><strong>Nama Peserta Didik</strong></th>
        <th><strong>Kelas Terakhir</strong></th>
        <th><strong>Program Keahlian</strong></th>
        <th><strong>Jumlah Mapel</strong></th>
        <th><strong>Jumlah Nilai</strong></th>
        <th><strong>Rata-rata</strong></th>
    </tr>
    @foreach (array_values($data) as $i => $t)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $t['siswa']->nisn }}</td>
            <td>{{ $t['siswa']->no_induk }}</td>
            <td>{{ strtoupper($t['siswa']->nama) }}</td>
            <td>{{ $t['kelas_terakhir'] }}</td>
            <td>{{ $t['program_keahlian'] }}</td>
            <td>{{ $t['jumlah_mapel'] }}</td>
            <td>{{ round($t['jumlah'], $desimal) }}</td>
            <td>{{ $t['rata_rata'] === null ? '' : round($t['rata_rata'], $desimal) }}</td>
        </tr>
    @endforeach
</table>
