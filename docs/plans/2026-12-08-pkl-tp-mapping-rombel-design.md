# Desain Perbaikan Mapping Rombel & TP Pembimbing PKL

**Tanggal:** 2026-12-08  
**Status:** Disetujui (Opsi 2 — Unified PKL Resolution)

## 1. Latar Belakang & Gejala
Berdasarkan laporan pengguna:
1. Guru pembimbing PKL yang membimbing di 2 rombel (`12-ATPH-1` dan `12-ATPH-2`) hanya melihat 1 rombel di menu **Referensi > Tujuan Pembelajaran > Petakan TP ke Rombongan Belajar**, padahal di menu **PKL > Perencanaan** kedua rombel muncul.
2. Guru pembimbing PKL dari rombel lain yang tercatat sebagai pembimbing di PKS/Prakerin Dapodik tidak melihat pilihan rombel sama sekali (*No data available*) saat mapping TP PKL.

## 2. Akar Masalah
1. **`ReferensiController::kondisiPembelajaran()`** ([ReferensiController.php](file:///c:/eRaporSMK/dataweb/app/Http/Controllers/ReferensiController.php#L145-L200)):
   - Klausa `orWhere('guru_id', ...)` dan `orWhere('guru_pengajar_id', ...)` tidak dibungkus dalam closure `where(function ...)`, sehingga merusak prioritas `AND` terhadap `sekolah_id`, `semester_id`, dan `mata_pelajaran_id`.
   - Cabang `orWhere` mewajibkan `kelompok_id` dan `no_urut` tidak `NULL`. Pada data sinkronisasi PKL (`800001000`), baris `pembelajaran` (terutama jika guru tercatat sebagai `guru_pengajar_id`) bisa memiliki `kelompok_id`/`no_urut` bernilai `NULL`, sehingga salah satu rombel terfilter keluar.
2. **Relasi `bimbing_pd` (PKS/Prakerin) belum dipakai di Mapping TP & `get_rombel()`**:
   - `ReferensiController::get_data()` (`data == 'rombel'`, `mapping == 1`), `ReferensiController::save_tp()` (`aksi == 'mapping'`), dan `PklController::get_rombel()` hanya memeriksa `pembelajaran.guru_id` dan `pembelajaran.guru_pengajar_id`.
   - Guru yang hanya ditugaskan sebagai pembimbing PKL melalui `bimbing_pd` → `akt_pd` → `anggota_akt_pd` → `anggota_rombel` tidak terjaring.
3. **`PklController::get_rombel()` & `ReferensiController::save_tp()` juga memiliki `orWhere` tanpa grouping**:
   - Di `PklController::get_rombel()` dan `ReferensiController::save_tp()` (`aksi == 'mapping'`), `orWhere('guru_pengajar_id', ...)` perlu dibungkus closure agar filter `semester_id`, `sekolah_id`, dan `mata_pelajaran_id` tetap mengikat.

## 3. Desain Solusi (Unified PKL Resolution)

### 3.1. Perbaikan `ReferensiController::kondisiPembelajaran()`
- Bungkus kondisi kepemilikan guru `(guru_id = X OR guru_pengajar_id = X)` di dalam satu closure `where(function ($q) ...)` sehingga filter umum (`sekolah_id`, `semester_id`, `mata_pelajaran_id`, `rombongan_belajar_id`, `pembelajaran_id`, dan kurikulum) selalu berlaku konsisten.
- Untuk kasus PKL (`$mata_pelajaran_id == '800001000'` atau saat `hasRole('pembimbing', request()->periode_aktif)` pada mapel `800001000`), jangan mensyaratkan `kelompok_id IS NOT NULL` dan `no_urut IS NOT NULL` agar baris `pembelajaran` PKL dengan `guru_id` maupun `guru_pengajar_id` tetap valid.
- Untuk mapel non-PKL, pertahankan syarat `kelompok_id IS NOT NULL` dan `no_urut IS NOT NULL`.

### 3.2. Resolusi Rombel PKL (`ReferensiController::get_data()` & `PklController::get_rombel()`)
- Saat `request()->data == 'rombel'` dan `$mata_pelajaran_id == '800001000'` (mapping TP PKL) di `ReferensiController`, serta pada `PklController::get_rombel()`, sebuah `RombonganBelajar` valid jika memenuhi salah satu kondisi:
  1. `whereHas('pembelajaran', ...)` untuk `mata_pelajaran_id = 800001000`, `semester_id`, `sekolah_id` (jika tersedia), dan `(guru_id = X OR guru_pengajar_id = X)` tanpa syarat `kelompok_id`/`no_urut`.
  2. **ATAU** rombel memiliki `pembelajaran` `800001000` pada `semester_id`/`sekolah_id` tersebut **DAN** memiliki siswa yang dibimbing oleh guru `X` melalui `anggota_rombel` → `anggota_akt_pd` → `akt_pd` → `bimbing_pd` (`guru_id = X`).

### 3.3. Penyelarasan Simpan Mapping (`ReferensiController::save_tp()`) & `PklController::get_tp()`
- Perbaiki grouping `orWhere` di `ReferensiController::save_tp()` pada blok `foreach (request()->rombongan_belajar_id as $rombongan_belajar_id)` maupun blok `else` (penghapusan mapping).
- Khusus ketika `$mata_pelajaran_id == '800001000'` pada `save_tp()`:
  - Cari `Pembelajaran` `800001000` di rombel tersebut dengan `(guru_id = X OR guru_pengajar_id = X)`.
  - Jika kosong, cek apakah guru `X` tercatat sebagai pembimbing di `bimbing_pd` untuk siswa pada `rombongan_belajar_id` tersebut (`anggota_rombel` → `anggota_akt_pd` → `akt_pd` → `bimbing_pd`). Jika ya, ambil `Pembelajaran` `800001000` pada rombel tersebut (dengan `sekolah_id` & `semester_id`) untuk dikaitkan ke `TpMapel`.
- Di `PklController::resolvePklGuruIds()` / `get_tp()`:
  - Pastikan guru pembimbing yang memetakan TP lewat jalur `bimbing_pd` tetap dapat melihat TP tersebut saat membuat Perencanaan PKL (`get_tp()`), dengan menyertakan `guru_id` dari `pembelajaran` `800001000` pada rombel bimbingannya jika diperlukan.

## 4. Rencana Verifikasi
Tambahkan dan jalankan feature test di `tests/Feature/PklPembimbingFilterTest.php` untuk memverifikasi:
1. Guru pembimbing PKL di 2 rombel (termasuk kombinasi `guru_id` dan `guru_pengajar_id` dengan `kelompok_id`/`no_urut` `NULL`) melihat kedua rombel di `/referensi/get-data` (`data=rombel`, `mapping=1`) dan berhasil menyimpan mapping untuk keduanya via `/referensi/tujuan-pembelajaran/save`.
2. Guru pembimbing PKL yang hanya tercatat di `bimbing_pd` (tanpa baris `pembelajaran` langsung di rombel target) melihat rombel target pada mapping TP PKL dan `PklController::get_rombel()`, serta dapat menyimpan dan mengambil TP di Perencanaan PKL (`get_tp()`).
3. Pemetaan TP mapel non-PKL tidak mengalami regresi akibat perubahan `kondisiPembelajaran()`.
