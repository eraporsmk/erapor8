<p align="center"><img src="http://app.erapor-smk.net/logo.png" width="600"></p>

## Server Requirements

PHP >= 8.2

Ctype PHP Extension

cURL PHP Extension

DOM PHP Extension

Fileinfo PHP Extension

Filter PHP Extension

Hash PHP Extension

Mbstring PHP Extension

OpenSSL PHP Extension

PCRE PHP Extension

PDO PHP Extension

Session PHP Extension

Tokenizer PHP Extension

XML PHP Extension

## Cara Install (Untuk Pengguna Baru)

- Clone Repositori ini

```bash
git clone https://github.com/eraporsmk/erapor8.git dataweb
cd dataweb
```

## Membuat file .env

```bash
cp .env.example .env
nano .env
```

- Koneksi Database

```bash
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=db_name
DB_USERNAME=db_user
DB_PASSWORD=db_pass
```

- Install Dependencies

```bash
composer install
```

## Pasang aplikasi (satu perintah)

```bash
php artisan app:install
```

Membuat APP_KEY, database (bila belum ada), tabel, dan data awal, lalu mengatur semester aktif sesuai tanggal.
Aman diulang bila terputus, dan **menolak berjalan** bila database sudah berisi data sekolah.

Setelah itu daftarkan sekolah lewat aplikasi sinkron Dapodik (**Registrasi ke e-Rapor**) atau
`php artisan app:register`, lalu login memakai email & password admin Dapodik.

## Panduan Aplikasi

- Panduan instal aplikasi. Silahkan download [disini](https://drive.google.com/file/d/16Y8zR9aGE5B7pJUqMh9f15t0dmglom53/view?usp=sharing)

- Panduan penggunaan aplikasi (Login Admin). silahkan download [disini](https://drive.google.com/file/d/1qo7zEbzcfCPGEtvoq3Lip_bZ3XE8c0uU/view?usp=drive_link)

- Panduan penggunaan aplikasi (Login Guru). silahkan download [disini](https://drive.google.com/file/d/1r0lyGxrSZs45KcItw1lk6Jkn2nby8hff/view?usp=drive_link)

## Untuk pengguna windows

- **Cara update dari GitHub ini: lihat [PANDUAN-UPDATE-WINDOWS.md](PANDUAN-UPDATE-WINDOWS.md)** (lewat git) atau [Panduan-Update-eRapor-Windows.docx](Panduan-Update-eRapor-Windows.docx) (lewat ZIP, versi Word)

- Untuk pengguna lama (Path Versi 8). Silahkan download [disini](https://sourceforge.net/projects/erapor8-patch/files/latest/download)

- Untuk pengguna baru (Fresh Installer Versi 8). silahkan download [disini](https://sourceforge.net/projects/eraporv8/files/latest/download)

## Cara Install (Untuk Pengguna Lama)

- Clone Repositori ini

```bash
git clone https://github.com/eraporsmk/erapor8.git dataweb
cd dataweb
```

## Membuat file .env

```bash
cp .env.example .env
nano .env
```

- Koneksi Database

```bash
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=db_name
DB_USERNAME=db_user
DB_PASSWORD=db_pass
```

- Install Dependencies

```bash
composer install
```

## Update Versi Aplikasi

```bash
php artisan app:update
```

Database **dibackup otomatis** lebih dulu, lalu update berjalan dalam satu transaksi: bila ada error atau ada data
yang berkurang, semua dibatalkan. Pilihan lain:

```bash
php artisan app:update --uji       # coba tanpa menyimpan apa pun
php artisan app:update --db-lewat  # tanpa backup (tidak disarankan)
php artisan app:update --help      # penjelasan lengkap
```

## Restore Database

Dari **Pengaturan → Backup/Restore Database**: pilih berkas dari daftar atau unggah `.zip`, klik **Restore**, ketik
`RESTORE`. Atau lewat terminal:

```bash
php artisan app:restore-backup     # pilih berkas dari daftar
php artisan app:restore-backup --uji   # uji saja: dijalankan penuh lalu dibatalkan
```

Berkas diperiksa dulu, database sekarang dibackup dulu, dan penggantian isi berjalan dalam satu transaksi: gagal di
tengah jalan (termasuk server mati) = dibatalkan, database tetap seperti semula. Unggah maks. 500 MB (per potongan);
tombol **Uji Restore** di halaman memastikan berkas bisa dipakai tanpa mengubah database. Langkah lengkap ada di
`PANDUAN-UPDATE-WINDOWS.md`.

## Kesehatan & Log

**Pengaturan → Kesehatan & Log** (khusus Admin):

- **Cek Kesehatan** memeriksa versi aplikasi dibandingkan versi database (apakah `app:update` belum dijalankan),
  koneksi dan ukuran database, Periode Aktif dibandingkan tanggal, backup terakhir, sisa ruang disk, folder yang harus
  bisa ditulis, `storage:link`, ekstensi dan `memory_limit` PHP, alat backup, dan `APP_DEBUG` di server publik.
  Halaman ini hanya memeriksa, tidak mengubah apa pun. Tombol **Salin Hasil** menyalin ringkasannya untuk dikirim saat
  meminta bantuan.
- **Log** membaca `storage/logs/*.log` dari bagian paling akhir, sehingga berkas ratusan MB tetap cepat dibuka dan
  hemat memori. Tersedia filter Error/Peringatan, pencarian (menelusuri ke bagian lebih lama dengan *Cari lebih jauh*),
  tombol **Unduh**, dan **Kosongkan** untuk berkas yang terlalu besar. `update.log` tidak bisa dikosongkan karena
  dipakai daftar backup.
- **Data Ganda** menampilkan data dobel hasil sinkron Dapodik di semester ini: rombel ganda, siswa ganda di rombel yang
  sama, siswa di lebih dari satu kelas reguler, mapel ganda di rombel yang sama, dan ekskul ganda. Isinya sama dengan
  `php artisan sinkron:cek-ganda` dan hanya membaca. Bila ada temuan, Cek Kesehatan ikut menampilkan peringatan.
- Menu **Kesehatan & Log** diberi tanda angka bila Cek Kesehatan menemukan masalah atau hal yang perlu diperhatikan
  (diperiksa saat aplikasi dibuka, disimpan 10 menit).

## Kesiapan Rapor

**Rapor → Kesiapan Rapor** (Admin) atau **Monitoring → Kesiapan Rapor** (Waka Kurikulum) menampilkan kelengkapan rapor
**semua rombel dalam satu tabel**: nilai mapel, catatan wali kelas, ketidakhadiran, ekskul, dan kenaikan kelas (semester
genap). Kokurikuler selalu ditampilkan sebagai **info** (walau masih 0) dan tidak menentukan status. Klik satu rombel untuk
melihat mapel dan guru yang belum mengisi. Tombol **Unduh Excel** berisi sheet per rombel dan sheet daftar mapel yang
belum lengkap, untuk mengingatkan guru. Mapel agama hanya menghitung siswa yang beragama sesuai mapel.

**Wali Kelas → Kesiapan Rapor** menampilkan hitungan yang sama untuk kelas wali sendiri, beserta **nama siswa** yang
belum punya catatan, ketidakhadiran, nilai ekskul, kenaikan kelas, dan nilai per mapel. Ada tautan **Isi Sekarang** ke
menu terkait dan tombol **Salin daftar untuk guru** untuk mengingatkan guru mapel.

## Unggah Excel Ketidakhadiran

Di **Wali Kelas → Ketidakhadiran**, tombol **Unduh Template** memberi berkas Excel berisi siswa kelas itu (beserta angka
yang sudah ada). Isi kolom Sakit, Izin, Tanpa Keterangan, lalu **Unggah Excel**. Angka masuk ke tabel dulu (baris
yang berubah ditandai) dan **belum tersimpan** sampai tombol Simpan ditekan. Rekap absensi lain juga bisa diunggah asal
punya kolom NISN atau Nama dan kolom Sakit, Izin, Tanpa Keterangan (atau S, I, A). Baris yang tidak cocok, ganda, atau
isiannya bukan angka dilewati dan disebutkan.

## Analisis Nilai

**Rapor → Analisis Nilai** (Admin) atau **Monitoring → Analisis Nilai** (Waka Kurikulum) menampilkan gambaran nilai akhir
rapor semester ini. Halaman ini hanya membaca data.

- **Ringkasan**: rata-rata sekolah, sebaran nilai, jumlah kelas-mapel yang perlu dicek, dan jumlah siswa yang punya nilai
  di bawah batas tuntas. Batas tuntas bisa diubah di halaman (bawaan 75, tersimpan di browser). Bila KKM pembelajaran
  diisi, KKM itu yang dipakai.
- **Per Kelas & Mapel**: jumlah dinilai, rata-rata, rentang, dan jumlah di bawah batas tuntas. Klik baris untuk melihat sebaran,
  atau klik angka merah untuk melihat nama siswa di bawah batas tuntas (juga di Rekap Mapel dan Rekap Kelas). Isian yang perlu dicek diberi tanda: *semua nilai sama*, *hampir semua sama* (≥ 90%
  siswa nilainya sama persis), *ada nilai 0*, dan *separuh lebih di bawah batas tuntas*. Nilai yang rapat (misalnya 82–86)
  dianggap wajar dan tidak ditandai.
- **Rekap Mapel**, **Rekap Kelas**, dan **Siswa Perlu Perhatian** (siswa dengan nilai di bawah batas tuntas, terbanyak lebih
  dulu, sebagai bahan remedial).
- **Unduh Excel** berisi keempat tabel itu.

Pembelajaran yang dihitung sama dengan Kesiapan Rapor.

## Nilai Ekskul Semua Siswa

**Nilai Akademik → Ekskul Semua Siswa** (pembina ekskul) menampilkan **semua anggota ekskul dalam satu tabel**, tanpa
memilih kelas satu per satu. Predikat dan deskripsi bisa diisi langsung per siswa. Saat predikat dipilih, deskripsi
terisi otomatis dari kalimat bawaan (misalnya *Sangat aktif dalam kegiatan PRAMUKA*). Kalimat itu bisa diatur lewat
**Atur kalimat otomatis** dan tersimpan di browser. **Isi Massal** bekerja seperti Wali Kelas → Kokurikuler: centang
siswa, pilih predikat dan/atau tulis deskripsi (`{nama}` diganti nama depan siswa, `{ekskul}` diganti nama ekskul),
lalu terapkan. Tersedia penyaring kelas, status (belum dinilai / belum disimpan), dan pencarian. Hanya pembina ekskul
itu (atau Admin) yang bisa menyimpan. Menu lama **Nilai Ekstrakurikuler** (per kelas) tetap ada, dan keduanya memakai
data yang sama.

## Edit file .env untuk menampilkan foto profile

```APP_URL=http://localhost:8154```

Sesuaikan dengan alamat/domain yang dipakai

Kemudian tambah kode dibawah ini agar laman register tidak tersedia

```APP_REGISTRATION=false```

## Catatan khusus pengguna windows

- Konfigurasi koneksi database seperti dibawah ini

```
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1

DB_PORT=58154
DB_DATABASE=windows
DB_USERNAME=windows
DB_PASSWORD=windows
```

## Catatan khusus untuk pengguna lama (ALL OS)

Untuk mengambil gambar/foto/logo yang telah di upload di aplikasi versi sebelumnya, silahkan copy dari aplikasi lama di folder storage/public, kemudian paste di aplikasi baru di folder storage/public

## Fitur Reset Password

Untuk mengaktifkan fitur reset password, silahkan edit file .env, cari kode dibawah ini:

```
MAIL_MAILER=smtp
MAIL_HOST=mailhog
MAIL_PORT=1025
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_ENCRYPTION=null
MAIL_FROM_ADDRESS="hello@example.com"
MAIL_FROM_NAME="${APP_NAME}"
```

Kemudian ganti dengan kode ini:

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=465
MAIL_USERNAME=eraporsmk@gmail.com
MAIL_PASSWORD=djpnstydwafqkygv
MAIL_ENCRYPTION=ssl
MAIL_FROM_ADDRESS=eraporsmk@gmail.com
MAIL_FROM_NAME="${APP_NAME}"
```

Kemudian simpan perubahan file .env lalu jalankan:

```
php artisan config:clear
```

Catatan: Tidak perlu merubah apapun, copy paste sesuai yang tertera di deskripsi

## Contributing

1. Fork it (<https://github.com/eraporsmk/erapor8/fork>)
2. Create your feature branch (`git checkout -b feature/fooBar`)
3. Commit your changes (`git commit -am 'Add some fooBar'`)
4. Push to the branch (`git push origin feature/fooBar`)
5. Create a new Pull Request
