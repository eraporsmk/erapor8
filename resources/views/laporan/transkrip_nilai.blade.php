{{-- Excel sheet "Transkrip": satu baris per siswa per mapel (App\Exports\TranskripNilaiExport). --}}
<table>
    <tr><td colspan="{{ 7 + count($kolom) }}"><strong>{{ strtoupper($judul) }}</strong></td></tr>
    <tr><td colspan="{{ 7 + count($kolom) }}">{{ $sekolah?->nama }}</td></tr>
    <tr><td colspan="{{ 7 + count($kolom) }}"></td></tr>
    <tr>
        <th><strong>No</strong></th>
        <th><strong>NISN</strong></th>
        <th><strong>NIS</strong></th>
        <th><strong>Nama Peserta Didik</strong></th>
        <th><strong>Kelompok</strong></th>
        <th><strong>Mata Pelajaran</strong></th>
        @foreach ($kolom as $k)
            <th><strong>{{ $k['kelas'] }} Smt {{ $k['semester'] }}</strong></th>
        @endforeach
        <th><strong>Rata-rata</strong></th>
    </tr>
    @php $no = 1; @endphp
    @foreach ($data as $t)
        @foreach ($t['kelompok'] as $kelompok => $daftar)
            @foreach ($daftar as $m)
                <tr>
                    <td>{{ $no++ }}</td>
                    <td>{{ $t['siswa']->nisn }}</td>
                    <td>{{ $t['siswa']->no_induk }}</td>
                    <td>{{ strtoupper($t['siswa']->nama) }}</td>
                    <td>{{ $kelompok }}</td>
                    <td>{{ $m['nama'] }}</td>
                    @foreach ($kolom as $k)
                        <td>{{ $m['nilai'][$k['kunci']] ?? '' }}</td>
                    @endforeach
                    <td>{{ $m['rata_rata'] === null ? '' : round($m['rata_rata'], $desimal) }}</td>
                </tr>
            @endforeach
        @endforeach
    @endforeach
</table>
