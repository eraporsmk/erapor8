{{-- Transkrip Nilai (PDF mPDF) — kop & tanda tangan dari Pengaturan Umum, data dari App\Services\TranskripNilai. --}}
@php
    $angka = fn ($n) => $n === null ? '' : number_format($n, 0, ',', '.');
    $desimal = fn ($n) => \App\Services\TranskripNilai::formatRata($n, $kop['desimal']);
    $kelasKolom = collect($t['kolom'])->groupBy('kelas');
    $jumlahKolom = 3 + count($t['kolom']);
    $sekolah = $kop['sekolah'];
    $siswa = $t['siswa'];
    $nomor = \App\Services\TranskripNilai::nomorSurat($kop['nomor'], $siswa, $kop['tahun']);
    $no = 1;
@endphp
<style>
    body { font-family: Arial, Helvetica, sans-serif; font-size: 9.5pt; color: #111; }
    .kop td { vertical-align: middle; }
    .garis-kop { border-top: 2.5pt solid #000; border-bottom: 0.8pt solid #000; height: 2pt; margin: 3pt 0 8pt; }
    .judul { text-align: center; font-size: 14pt; font-weight: bold; letter-spacing: 3px; }
    .nomor { text-align: center; font-size: 10pt; margin-top: 2pt; }
    .identitas td { padding: 1pt 0; font-size: 9.5pt; vertical-align: top; }
    .nilai { border-collapse: collapse; width: 100%; margin-top: 6pt; }
    .nilai th, .nilai td { border: 0.6pt solid #444; padding: 2.2pt 4pt; }
    .nilai th { background-color: #e9edf3; font-size: 8.5pt; text-align: center; }
    .nilai td.angka { text-align: center; }
    .nilai tr.kelompok td { background-color: #f4f6f9; font-weight: bold; font-size: 9pt; }
    .nilai tr.total td { font-weight: bold; background-color: #e9edf3; }
    .catatan { font-size: 7.5pt; color: #555; margin-top: 4pt; }
</style>

@if ($kop['kop_gambar'])
<img src="{{ $kop['kop_gambar'] }}" style="width: 100%;">
@else
<table class="kop" width="100%">
    <tr>
        <td width="16%" style="text-align: left;">
            @if ($kop['logo_dinas'])<img src="{{ $kop['logo_dinas'] }}" style="height: 22mm;">@endif
        </td>
        <td width="68%" style="text-align: center;">
            @if ($kop['kop_provinsi'])<div style="font-size: 13pt;">{{ $kop['kop_provinsi'] }}</div>@endif
            <div style="font-size: 13pt; font-weight: bold;">DINAS PENDIDIKAN</div>
            <div style="font-size: 17pt; font-weight: bold;">{{ strtoupper($sekolah->nama) }}</div>
            <div style="font-size: 9pt;">
                {{ collect([$sekolah->alamat, $sekolah->desa_kelurahan, $sekolah->kecamatan, $sekolah->kabupaten])->filter()->implode(', ') }}{{ $sekolah->kode_pos ? ' ' . $sekolah->kode_pos : '' }}
            </div>
            <div style="font-size: 9pt;">
                {{ collect([
                    $sekolah->no_telp ? 'Telp. ' . $sekolah->no_telp : null,
                    $sekolah->email ? 'Email: ' . $sekolah->email : null,
                    $sekolah->website ? 'Website: ' . preg_replace('#^https?://#', '', $sekolah->website) : null,
                    $sekolah->npsn ? 'NPSN: ' . $sekolah->npsn : null,
                ])->filter()->implode('  |  ') }}
            </div>
        </td>
        <td width="16%" style="text-align: right;">
            @if ($kop['logo_sekolah'])<img src="{{ $kop['logo_sekolah'] }}" style="height: 22mm;">@endif
        </td>
    </tr>
</table>
<div class="garis-kop"></div>
@endif

<div class="judul">TRANSKRIP NILAI</div>
@if ($nomor !== '')<div class="nomor">Nomor: {{ $nomor }}</div>@endif
<div style="height: 6pt;"></div>

<table class="identitas" width="100%">
    <tr>
        <td width="20%">Nama Peserta Didik</td><td width="2%">:</td><td width="36%"><b>{{ strtoupper($siswa->nama) }}</b></td>
        <td width="17%">NISN</td><td width="2%">:</td><td width="23%">{{ $siswa->nisn }}</td>
    </tr>
    <tr>
        <td>Tempat, Tanggal Lahir</td><td>:</td><td>{{ $siswa->tempat_tanggal_lahir }}</td>
        <td>NIS</td><td>:</td><td>{{ $siswa->no_induk }}</td>
    </tr>
    <tr>
        <td>Program Keahlian</td><td>:</td><td>{{ $t['program_keahlian'] }}</td>
        <td>Kelas Terakhir</td><td>:</td><td>{{ $t['kelas_terakhir'] }}</td>
    </tr>
    @if ($t['tahun_masuk'])
        <tr>
            <td>Tahun Pelajaran Masuk</td><td>:</td><td>{{ $t['tahun_masuk'] }}</td>
            <td></td><td></td><td></td>
        </tr>
    @endif
</table>

<table class="nilai">
    <thead>
        <tr>
            <th rowspan="2" width="5%">No</th>
            <th rowspan="2">Mata Pelajaran</th>
            @foreach ($kelasKolom as $kelas => $isi)
                <th colspan="{{ count($isi) }}">Kelas {{ $kelas }}</th>
            @endforeach
            <th rowspan="2" width="10%">Rata-rata</th>
        </tr>
        <tr>
            @foreach ($t['kolom'] as $k)
                <th width="7%">Smt {{ $k['semester'] }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($t['kelompok'] as $kelompok => $daftar)
            <tr class="kelompok"><td colspan="{{ $jumlahKolom }}">{{ $kelompok }}</td></tr>
            @foreach ($daftar as $m)
                <tr>
                    <td class="angka">{{ $no++ }}</td>
                    <td>{{ $m['nama'] }}</td>
                    @foreach ($t['kolom'] as $k)
                        <td class="angka">{{ $angka($m['nilai'][$k['kunci']] ?? null) }}</td>
                    @endforeach
                    <td class="angka"><b>{{ $desimal($m['rata_rata']) }}</b></td>
                </tr>
            @endforeach
        @empty
            <tr><td colspan="{{ $jumlahKolom }}" class="angka">Belum ada nilai akhir rapor.</td></tr>
        @endforelse
        @if ($t['jumlah_mapel'])
            <tr class="total">
                <td colspan="{{ $jumlahKolom - 1 }}" style="text-align: right;">Jumlah</td>
                <td class="angka">{{ $desimal($t['jumlah']) }}</td>
            </tr>
            <tr class="total">
                <td colspan="{{ $jumlahKolom - 1 }}" style="text-align: right;">Rata-rata Nilai</td>
                <td class="angka">{{ $desimal($t['rata_rata']) }}</td>
            </tr>
        @endif
    </tbody>
</table>
<div class="catatan">Nilai diambil dari nilai akhir rapor setiap semester. Rata-rata dihitung dari semester yang memiliki nilai.</div>

{{--
    Pas foto (Pengaturan Umum → Pas Foto di Transkrip, setting transkrip_foto & transkrip_foto_atur): $foto null = mati,
    baris TTD seperti semula. Menyala: kolom kosong | kotak foto rata kanan | TTD 42%; siswa belum berfoto = kotak kosong.
    Angka dari FotoSiswa::tataTranskrip() (geser = lebar kolom & padding, mPDF mengabaikan margin negatif).
    autosize="1.1" (foto menyala): mPDF hanya boleh mengecilkan tabel ini 10% agar muat di sisa halaman (bawaannya
    sampai 40%: foto 4 x 6 membuat huruf TTD mengecil); bila tetap tidak muat, blok tanda tangan pindah utuh ke halaman
    berikutnya.
--}}
<table width="100%" @if ($foto) autosize="1.1" @endif style="margin-top: {{ $foto ? $foto['jarak_atas'] . 'mm' : '10pt' }}; page-break-inside: avoid;">
    <tr>
        @if ($foto)
            <td style="width: {{ $foto['kiri'] }}%;"></td>
            <td style="width: {{ $foto['kolom_foto'] }}%; padding: {{ $foto['foto_atas'] }}mm {{ $foto['celah'] }}mm 0 0; vertical-align: top;" align="right">
                <table style="border-collapse: collapse; width: {{ $foto['lebar'] }}mm;">
                    <tr>
                        @if ($foto['path'])
                            <td style="width: {{ $foto['lebar'] }}mm; height: {{ $foto['tinggi'] }}mm; border: 0.6pt solid #000; padding: 0;">
                                <img src="{{ $foto['path'] }}" style="width: {{ $foto['lebar'] }}mm; height: {{ $foto['tinggi'] }}mm;">
                            </td>
                        @else
                            <td style="width: {{ $foto['lebar'] }}mm; height: {{ $foto['tinggi'] }}mm; border: 0.6pt solid #000; text-align: center; vertical-align: middle; font-size: 9pt; color: #444;">
                                Pas Foto<br>{{ $foto['label'] }}
                            </td>
                        @endif
                    </tr>
                </table>
            </td>
        @else
            <td width="58%"></td>
        @endif
        <td width="42%" style="font-size: 10.5pt; line-height: 1.4;{{ $foto ? ' padding-top: ' . $foto['ttd_atas'] . 'mm; vertical-align: top;' : '' }}">
            {{ $kop['tempat'] }}, {{ $kop['tanggal'] }}<br>
            {{ $kop['jabatan'] }},<br>
            @if ($kop['ttd_kepsek'])
                <img src="{{ $kop['ttd_kepsek'] }}"
                     @if ($kop['ttd_tinggi']) height="{{ $kop['ttd_tinggi'] }}px" @else style="height: 20mm;" @endif
                     @if ($kop['ttd_lebar']) width="{{ $kop['ttd_lebar'] }}px" @endif><br>
            @else
                <br><br><br><br><br>
            @endif
            <b><u>{{ $kop['kepala_sekolah']?->nama_lengkap }}</u></b><br>
            NIP. {{ $kop['kepala_sekolah']?->nip ?: '-' }}
        </td>
    </tr>
</table>
