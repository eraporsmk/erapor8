@extends('layouts.cetak')
@section('content')
    {{-- Pratinjau tanda tangan wali kelas: blok bawah halaman lampiran rapor (rapor_lampiran) dengan contoh tanggal. --}}
    <p style="text-align:center;"><strong>PRATINJAU TANDA TANGAN WALI KELAS</strong></p>
    <p style="text-align:center; font-size:11px;">
        Bagian bawah lembar rapor persis seperti saat dicetak.
        @if (!$tampil_di_rapor)
            <br><strong>Catatan: Admin sedang mematikan "Tampilkan TTD Wali Kelas di Rapor", tanda tangan ini belum ikut tercetak.</strong>
        @endif
    </p>
    <br>
    <table width="100%">
        <tr>
            <td style="width:40%">
                <p>Orang Tua/Wali</p><br>
                <br>
                <br>
                <br>
                <p>...................................................................</p>
            </td>
            <td style="width:5%"></td>
            <td style="width:55%; text-align: right;">
                <table width="auto">
                    <tr>
                        <td style="text-align: left;">
                            <p>Kota, {{ now()->locale('id')->translatedFormat('d F Y') }}<br>Wali Kelas</p><br>
                            @include('cetak.ttd_wali_kelas')
                            <p>
                                <strong><u>{{ $guru->nama_lengkap }}</u></strong><br />
                                NIP. {{ $guru->nip }}
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
@endsection
