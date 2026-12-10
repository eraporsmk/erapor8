{{--
    Area tanda tangan Wali Kelas (antara "Wali Kelas" dan nama). Tingginya TETAP 20 mm (TandaTanganGuru::AREA),
    ada/tidaknya scan TTD & ukuran/geserannya tidak mengubah letak nama. $ttd_walas dari TandaTanganGuru::cetak():
    ['path' => berkas PNG, 'gaya' => style <img> berisi tinggi + margin hasil hitungan], null = ruang tanda tangan basah.
--}}
<table style="border-collapse:collapse;">
    <tr>
        <td style="height:20mm; vertical-align:top;">
            @if (!empty($ttd_walas))
                <img src="{{ $ttd_walas['path'] }}" style="{{ $ttd_walas['gaya'] }}">
            @else
                &nbsp;
            @endif
        </td>
    </tr>
</table>
