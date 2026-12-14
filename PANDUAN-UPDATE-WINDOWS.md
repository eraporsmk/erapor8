# Panduan Update e-Rapor SMK di Windows (dari GitHub)

Untuk e-Rapor yang dipasang dengan installer Windows, di folder `C:\eRaporSMK\dataweb`.

---

## 1. Backup database: otomatis

`php artisan app:update` **selalu membackup database lebih dulu** sebelum mengubah apa pun. Berkas backup tampil di
**Pengaturan → Backup/Restore Database** (bisa diunduh). Sesekali simpan salinannya di flashdisk atau Google Drive.

## 2. Jalankan update

1. Klik **Start**, ketik `cmd`, klik kanan **Command Prompt** → **Run as administrator**.
2. Ketik perintah ini satu per satu, tekan **Enter** setiap baris:

```
cd C:\eRaporSMK\dataweb
git stash
git pull origin main
php artisan app:update
```

   `php artisan app:update` sudah termasuk **backup database**, **migrate** (perubahan tabel database) dan
   bersih-bersih cache, jadi tidak perlu menjalankan `php artisan migrate` sendiri. Tunggu sampai muncul
   **UPDATE BERHASIL** dan kembali ke `C:\eRaporSMK\dataweb>`.
3. Buka e-Rapor di browser, tekan **Ctrl + F5**.

Selesai. Lakukan langkah 1–2 setiap kali ada pembaruan.

---

## Pengaman data saat update

`php artisan app:update` melindungi database secara otomatis, berlapis:

- **Backup otomatis** sebelum update (Windows & Linux). Jika backup gagal, update **dihentikan** sebelum database
  disentuh; tidak ada yang berubah.
- Selama update, e-Rapor menampilkan **"sedang pemeliharaan"** supaya tidak ada yang sedang input nilai. Setelah
  selesai (berhasil maupun gagal) e-Rapor dibuka kembali otomatis.
- Semua perubahan database dijalankan sekaligus. Jika ada **error**, atau ada **data yang berkurang** (misalnya data
  siswa atau akun pengguna terhapus), update **dibatalkan** dan database **kembali persis seperti sebelum update**.
- Semester aktif diatur otomatis sesuai tanggal: **Juli–Desember = Ganjil**, **Januari–Juni = Genap**. Jika perlu
  semester lain, ubah di **Pengaturan → Umum → Periode Aktif**.
- Riwayat setiap update tercatat di `storage\logs\update.log`.

### Mencoba update tanpa risiko

Untuk memastikan update baru aman sebelum dijalankan sungguhan:

```
php artisan app:update --uji
```

Semua langkah update dijalankan lalu **dibatalkan semuanya**, jadi tidak ada yang tersimpan. Jika muncul
**"UJI SELESAI: update ini AMAN dijalankan"**, lanjutkan dengan `php artisan app:update`.

### Pilihan perintah update

| Perintah | Kapan dipakai |
|---|---|
| `php artisan app:update` | Update biasa. **Backup dulu**, lalu update. Disarankan. |
| `php artisan app:update --uji` | Mencoba update tanpa menyimpan apa pun (tanpa backup, semua dibatalkan di akhir). |
| `php artisan app:update --db-lewat` | Update **tanpa backup** (misalnya disk penuh dan sudah backup manual). Tetap dilindungi pembatalan otomatis. |
| `php artisan app:update --help` | Menampilkan penjelasan perintah di atas. |

### Jika muncul "BACKUP GAGAL"

```
 BACKUP GAGAL
 Masalah : Backup database tidak berhasil dibuat.
 Status  : Update DIHENTIKAN. Database BELUM diubah sama sekali, data Anda aman.
```

Database tidak berubah. Pilih salah satu:
1. Perbaiki penyebabnya (biasanya ruang disk penuh), lalu ulangi `php artisan app:update`.
2. Backup manual dari **Pengaturan → Backup/Restore Database**, lalu jalankan `php artisan app:update --db-lewat`.

### Jika muncul "UPDATE GAGAL"

```
 UPDATE GAGAL
  Langkah : Cek data
  Masalah : Ada data yang berkurang:
            - Tabel users berkurang dari 1.234 menjadi 0
  Status  : SEMUA perubahan database DIBATALKAN. Data Anda aman, sama seperti sebelum update.
```

1. **Data Anda aman.** Database sudah dikembalikan seperti sebelum update.
2. **Jangan ulangi update.** Salin (foto) pesan tersebut dan laporkan ke pengembang.
3. Aplikasi tetap bisa dipakai. Jika ada halaman yang error karena kode sudah versi baru tetapi database masih versi
   lama, teknisi dapat mengembalikan kode ke versi sebelum `git pull`:
   ```
   git reset --hard ORIG_HEAD
   ```

### Jika update terputus (CMD ditutup, mati listrik)

Database tidak berubah (perubahan yang belum selesai dibatalkan otomatis oleh PostgreSQL), tetapi e-Rapor bisa
tertahan di tampilan "sedang pemeliharaan". Buka kembali dengan:

```
cd C:\eRaporSMK\dataweb
php artisan up
```

lalu ulangi `php artisan app:update`.

### Jangan jalankan perintah ini di e-Rapor yang sudah berisi data

`php artisan db:seed`, `php artisan migrate:fresh`, `php artisan migrate:refresh`, `php artisan db:wipe`.
Perintah tersebut hanya untuk instalasi baru dan bisa mengosongkan database. `db:seed` dan `app:install` kini menolak
berjalan bila database sudah berisi data sekolah. Untuk mengembalikan database dari backup, pakai **Restore** di bawah.

---

## Restore (mengembalikan database dari backup)

Restore **mengganti seluruh isi database** dengan isi berkas backup. Data yang diinput setelah tanggal backup itu
hilang, jadi pastikan berkasnya benar.

### Lewat halaman (disarankan)

1. Login sebagai Admin, buka **Pengaturan → Backup/Restore Database**.
2. Pilih berkas:
   - dari **daftar backup** (kolom *Asal*: Backup manual, Sebelum app:update, Sebelum restore, Unggahan), atau
   - **unggah** berkas `.zip` sendiri (maks. **500 MB**; diunggah per potongan, jadi tidak terbatas pengaturan PHP).
     Berkas langsung diperiksa; berkas yang bukan backup e-Rapor ditolak.
3. Klik **Restore**. Jendela restore menampilkan isi berkas (jumlah tabel & data, tanggal dibuat), **database tujuan
   beserta versi PostgreSQL-nya** (cocok / tidak cocok dengan berkas), dan **kapan backup terakhir database sekarang
   dibuat**. Biarkan **"Backup database sekarang dulu"** tetap dicentang.
4. Ragu berkasnya bisa dipakai? Klik **Uji Restore (tidak menyimpan)**: seluruh proses dijalankan lalu dibatalkan,
   database tidak berubah. Bila uji berhasil, klik **Lanjut Restore Sungguhan**.
5. Ketik `RESTORE`, lalu klik **Restore Sekarang**. Progres tampil per tahap: Periksa berkas → Backup dulu → Ganti
   isi database → Penyesuaian versi.
6. Selesai: semua pengguna harus **login ulang**.

Bila gagal, jendela restore menampilkan **apa yang terjadi**, apakah database berubah (biasanya *tidak berubah*),
**langkah yang bisa dilakukan**, dan **Detail teknis** (tombol *Salin detail* untuk dikirim ke teknisi).

Pengaman:
- Berkas diperiksa dulu tanpa menyentuh database (ZIP utuh, berisi dump e-Rapor, tidak ada perintah berbahaya).
- Database sekarang dibackup dulu (asal **Sebelum restore** di daftar), jadi restore bisa dibatalkan dengan me-restore
  berkas itu.
- Penggantian isi database berjalan dalam **satu transaksi**: bila gagal di tengah jalan (berkas rusak, server mati,
  listrik padam), PostgreSQL membatalkan semuanya dan **database tetap seperti sebelum restore**.
- Selama restore aplikasi dalam mode pemeliharaan, sehingga tidak ada input nilai yang terpotong.
- Server PostgreSQL lama: pengaturan yang tidak dikenalnya (mis. `lock_timeout` di bawah versi 9.3) dilewati otomatis.
- Berkas yang lebih besar dari 500 MB bisa disalin langsung ke folder
  `C:\eRaporSMK\dataweb\storage\app\private\e-rapor-smk\`, lalu muat ulang halaman.

### Lewat CMD

```
cd C:\eRaporSMK\dataweb
php artisan app:restore-backup
```

Pilih nomor berkas, lalu ketik `yes`. Pengamannya sama dengan restore lewat halaman. CMD juga menampilkan versi
PostgreSQL dan nama database tujuan — bandingkan dengan yang tampil di halaman bila hasil keduanya berbeda.
`php artisan app:restore-backup --uji` menjalankan uji restore (dibatalkan di akhir, database tidak berubah). `php artisan app:restore` langsung
memakai backup **terbaru** (menurut waktu).

Bila restore terhenti dan e-Rapor tertahan di "sedang pemeliharaan", jalankan `php artisan up`. Database tidak berubah
bila restore terhenti sebelum selesai.

---

## Instalasi baru (database masih kosong)

Setelah `.env` berisi koneksi database dan `composer install` selesai, cukup satu perintah:

```
php artisan app:install
```

Perintah ini membuat database (bila belum ada), tabel, dan data awal, lalu mengatur semester aktif. Setelah itu
daftarkan sekolah lewat aplikasi sinkron Dapodik (**Registrasi ke e-Rapor**) atau `php artisan app:register`, dan
login memakai email & password admin Dapodik.

---

## Hanya sekali: arahkan ke GitHub ini

Kalau sebelumnya e-Rapor diupdate dari repo resmi (`eraporsmk/erapor8`), jalankan ini **sekali saja** sebelum langkah 2:

```
cd C:\eRaporSMK\dataweb
git config --global --add safe.directory C:/eRaporSMK/dataweb
git remote set-url origin https://github.com/codeteam22/erapor8.git
```

Cek dengan `git remote -v`. Harus muncul `codeteam22/erapor8`.

---

## Kalau muncul pesan error

| Pesan di CMD | Yang dilakukan |
|---|---|
| `'git' is not recognized` | Install **Git for Windows** dari <https://git-scm.com>, lalu tutup dan buka lagi CMD. |
| `detected dubious ownership` | Jalankan baris `git config --global --add safe.directory C:/eRaporSMK/dataweb`, lalu ulangi. |
| `not a git repository` | Folder belum terhubung ke GitHub. Jalankan sekali (pastikan sudah backup):<br>`git init`<br>`git remote add origin https://github.com/codeteam22/erapor8.git`<br>`git fetch origin main`<br>`git reset --hard origin/main`<br>lalu `php artisan app:update`. |
| `Class ... not found` | Jalankan `composer install --no-dev`, lalu `php artisan app:update`. |

Catatan:
- `git stash` menyimpan sementara perubahan di komputer supaya update tidak bentrok.
- Data sekolah, foto, dan file `.env` **tidak** ikut berubah.
