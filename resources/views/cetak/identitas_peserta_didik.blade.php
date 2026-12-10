@extends('layouts.cetak')
@use('App\Services\FotoSiswa')
@section('content')
    <div class="text-center">
        <h4>KETERANGAN TENTANG DIRI PESERTA DIDIK</h4><br>
        <br>
        <br>
    </div>
    <table width="100%" id="alamat">
        <tr>
            <td style="width: 5%;">1.</td>
            <td style="width: 35%;padding:5px;">Nama Peserta Didik (Lengkap)</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ strtoupper($pd->nama) }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">2.</td>
            <td style="width: 35%;padding:5px;">Nomor Induk/NISN</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ $pd->no_induk . ' / ' . $pd->nisn }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">3.</td>
            <td style="width: 35%;padding:5px;">Tempat, Tanggal Lahir</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">
                {{ ucwords(strtolower($pd->tempat_lahir)) . ', ' . $pd->tanggal_lahir_indo }}
            </td>
        </tr>
        <tr>
            <td style="width: 5%;">4.</td>
            <td style="width: 35%;padding:5px;">Jenis Kelamin</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ $pd->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan' }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">5.</td>
            <td style="width: 35%;padding:5px;">Agama</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ $pd->agama ? $pd->agama->nama : '' }}
            </td>
        </tr>
        <tr>
            <td style="width: 5%;">6.</td>
            <td style="width: 35%;padding:5px;">Status dalam Keluarga</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ $pd->status }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">7.</td>
            <td style="width: 35%;padding:5px;">Anak Ke</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ $pd->anak_ke ? $pd->anak_ke : '' }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">8.</td>
            <td style="width: 35%;padding:5px;">Alamat Peserta Didik</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ ucwords(strtolower($pd->alamat)) }} RT
                {{ $pd->rt }} / RW {{ $pd->rw }},
                {{ ucwords(strtolower($pd->desa_kelurahan)) }}
                {{ ucwords(strtolower($pd->kecamatan)) }}
                {{ $pd->wilayah->parrentRecursive->parrentRecursive->nama }}
                {{ $pd->kode_pos }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">9.</td>
            <td style="width: 35%;padding:5px;">Nomor Telepon Rumah</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ $pd->no_hp ? $pd->no_hp : '-' }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">10.</td>
            <td style="width: 35%;padding:5px;">Sekolah Asal</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">
                {{ $pd->sekolah_asal ? $pd->sekolah_asal : '-' }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">11.</td>
            <td style="width: 35%;padding:5px;">Diterima di sekolah ini</td>
            <td style="width: 5%">:</td>
            <td style="width: 58%">&nbsp;</td>
        </tr>
        <tr>
            <td style="width: 5%;">&nbsp;</td>
            <td style="width: 35%;padding:5px;">Di kelas</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">
                {{ $pd->diterima_kelas ? $pd->diterima_kelas : '-' }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">&nbsp;</td>
            <td style="width: 35%;padding:5px;">Pada tanggal</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ $pd->diterima }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">&nbsp;</td>
            <td style="width: 35%;padding:5px;">Nama Orang Tua</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">&nbsp;</td>
        </tr>
        <tr>
            <td style="width: 5%;">&nbsp;</td>
            <td style="width: 35%;padding:5px;">a. Ayah</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ strtoupper($pd->nama_ayah) }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">&nbsp;</td>
            <td style="width: 35%;padding:5px;">b. Ibu</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ strtoupper($pd->nama_ibu) }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">12.</td>
            <td style="width: 35%;padding:5px;">Alamat Orang Tua</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ ucwords(strtolower($pd->alamat)) }} RT
                {{ $pd->rt }} / RW {{ $pd->rw }},
                {{ ucwords(strtolower($pd->desa_kelurahan)) }}
                {{ ucwords(strtolower($pd->kecamatan)) }}
                {{ $pd->wilayah->parrentRecursive->parrentRecursive->nama }}
                {{ $pd->kode_pos }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">&nbsp;</td>
            <td style="width: 35%;padding:5px;">Nomor Telepon Rumah</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ $pd->no_telp ? $pd->no_telp : '-' }}
            </td>
        </tr>
        <tr>
            <td style="width: 5%;">13.</td>
            <td style="width: 35%;padding:5px;">Pekerjaan Orang Tua</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">&nbsp;</td>
        </tr>
        <tr>
            <td style="width: 5%;">&nbsp;</td>
            <td style="width: 35%;padding:5px;">a. Ayah</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ $pd->pekerjaan_ayah->nama }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">&nbsp;</td>
            <td style="width: 35%;padding:5px;">b. Ibu</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">{{ $pd->pekerjaan_ibu->nama }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">14.</td>
            <td style="width: 35%;padding:5px;">Nama Wali Peserta Didik</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">
                {{ $pd->nama_wali ? $pd->nama_wali : '-' }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">15.</td>
            <td style="width: 35%;padding:5px;">Alamat Wali Peserta Didik</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">
                {{ $pd->nama_wali ? $pd->alamat_wali : '-' }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">&nbsp;</td>
            <td style="width: 35%;padding:5px;">Nomor Telepon Rumah</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">
                {{ $pd->nama_wali ? $pd->telp_wali : '-' }}</td>
        </tr>
        <tr>
            <td style="width: 5%;">16.</td>
            <td style="width: 35%;padding:5px;">Pekerjaan Wali Peserta Didik</td>
            <td style="width: 1%;">:</td>
            <td style="width: 58%">
                {{ $pd->nama_wali ? $pd->pekerjaan_wali->nama : '-' }}</td>
        </tr>
    </table>
    <?php
    $ks = get_setting('jabatan', $pd->sekolah_id, $pd->kelas->semester_id);
    $jabatan = str_replace('Plh. ', '', $ks);
    $jabatan = str_replace('Plt. ', '', $jabatan);
    $extend = str_replace('Kepala Sekolah', '', $ks);
    $extend = str_replace(' ', '', $extend);
    $tata = FotoSiswa::tataCover($pd->sekolah_id);
    ?>
    {{--
        Kotak Pas Foto (bawaan 3 x 4 cm = 30 x 40 mm) di tabel sendiri berukuran tetap: ukuran gambar tanda tangan
        (ttd_tinggi/ttd_lebar) tidak ikut membesarkan kotak foto. Ukuran & geser diatur Admin di Pengaturan Umum →
        Pas Foto di Cover (setting foto_cover); semua angka dari FotoSiswa::tataCover(). mPDF mengabaikan margin negatif
        pada tabel, maka geser = lebar kolom & padding: kolom kosong | kolom foto (rata kanan) | "Plh."/"Plt." | 50% TTD.
        Geser ke atas mengurangi jarak baris ke tabel di atasnya; sel TTD diberi padding-top sama agar tetap di tempat.
    --}}
    <table width="100%" style="margin-top:{{ $tata['jarak_atas'] }}mm;">
        <tr>
            <td style="width: {{ $tata['kiri'] }}%;"></td>
            <td style="width: {{ $tata['kolom_foto'] }}%; padding:{{ $tata['foto_atas'] }}mm {{ $tata['celah'] }}mm 0 0; vertical-align:top;" align="right">
                <table style="border-collapse:collapse; width:{{ $tata['lebar'] }}mm;">
                    <tr>
                        {{-- Foto siswa tampil bila Admin menyalakan "Tampilkan foto di rapor" (setting foto_rapor) dan siswa punya foto. --}}
                        @if ($fotoRapor = (FotoSiswa::tampilDiRapor($pd->sekolah_id) ? FotoSiswa::pathCetak($pd) : null))
                            <td style="width:{{ $tata['lebar'] }}mm; height:{{ $tata['tinggi'] }}mm; border:1px solid #000000; padding:0;">
                                <img src="{{ $fotoRapor }}" style="width:{{ $tata['lebar'] }}mm; height:{{ $tata['tinggi'] }}mm;" />
                            </td>
                        @else
                            <td style="width:{{ $tata['lebar'] }}mm; height:{{ $tata['tinggi'] }}mm; border:1px solid #000000; text-align:center; vertical-align:middle;">
                                Pas Foto<br>{{ $tata['label'] }}
                            </td>
                        @endif
                    </tr>
                </table>
            </td>
            <td style="width: {{ $tata['plh'] }}%; padding-right:0px; padding-top:{{ $tata['ttd_atas'] }}mm; vertical-align:top;" class="text-right">
                <br>{{ $extend }}
            </td>
            <td style="width: 50%; padding:5px; padding-top:{{ $tata['ttd_atas'] + 1.3 }}mm; vertical-align:top;">
                <div style="padding-bottom:5px;">
                    {{ str_replace('Kab. ', '', $pd->sekolah->kabupaten) }},
                    {{ $pd->diterima }}<br />{{ $jabatan }}
                </div>
                @if (get_setting('ttd_kepsek_cover', $pd->sekolah_id) !== '0' && get_setting('ttd_kepsek', $pd->sekolah_id, $pd->kelas->semester_id))
                    <div>
                        <img src="{{ public_path('.' . get_setting('ttd_kepsek', $pd->sekolah_id, $pd->kelas->semester_id)) }}"
                            height="{{ get_setting('ttd_tinggi', $pd->sekolah_id, $pd->kelas->semester_id) . 'px' }}"
                            width="{{ get_setting('ttd_lebar', $pd->sekolah_id, $pd->kelas->semester_id) . 'px' }}"
                            class="ttd_kepsek">
                    </div>
                @else
                    {{-- Ruang tanda tangan basah. mPDF mengabaikan height pada <div> kosong (dulu nama kepsek jadi menempel
                         ke "Kepala Sekolah"), tinggi sel tabel dipatuhi. --}}
                    <table style="border-collapse:collapse;">
                        <tr>
                            <td style="height:22mm;">&nbsp;</td>
                        </tr>
                    </table>
                @endif
                <div style="padding-top:5px;">
                <strong><u>
                        @if ($pd->kelas->sekolah->kasek)
                            {{ $pd->kelas->sekolah->kasek->nama_lengkap }}
                        @elseif($pd->kelas->sekolah->kepala_sekolah)
                            {{ $pd->kelas->sekolah->kepala_sekolah?->nama_lengkap }}
                        @endif
                    </u></strong>
                <br>NIP.
                @if ($pd->kelas->sekolah->kasek)
                    {{ $pd->kelas->sekolah->kasek->nip }}
                @elseif($pd->kelas->sekolah->kepala_sekolah)
                    {{ $pd->kelas->sekolah->kepala_sekolah?->nip }}
                @endif
                </div>
            </td>
        </tr>
    </table>
@endsection
