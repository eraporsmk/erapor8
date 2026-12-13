{{--
    Area tanda tangan Wali Kelas (antara "Wali Kelas" dan nama). Tingginya TETAP 20 mm (TandaTanganGuru::AREA),
    ada/tidaknya scan TTD & ukuran/geserannya tidak mengubah letak nama. $ttd_walas dari TandaTanganGuru::cetak():
    ['path' => berkas PNG, 'gaya' => style <img> berisi tinggi + margin hasil hitungan], null = ruang tanda tangan basah.

    Sengaja <img> di dalam <div>, BUKAN tabel bersarang: tabel bersarang membuat mPDF menyempitkan tabel
    "width=auto" di sekitarnya sehingga tanggal & nama wali kelas terlipat. Tanpa TTD dipakai gambar transparan
    1x1 setinggi area agar strukturnya sama persis dengan yang ber-TTD (letak nama identik).
--}}
<div>
    @if (!empty($ttd_walas))
        <img src="{{ $ttd_walas['path'] }}" style="{{ $ttd_walas['gaya'] }}">
    @else
        <img src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADUlEQVQI12P4//8/AwAI/AL+XJ/P2gAAAABJRU5ErkJggg==" style="height:20mm; width:1mm;">
    @endif
</div>
