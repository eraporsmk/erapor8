# Panduan Update e-Rapor SMK di Windows (dari GitHub)

Untuk e-Rapor yang dipasang dengan installer Windows, di folder `C:\eRaporSMK\dataweb`.

---

## 1. Backup dulu (sangat disarankan)

Login sebagai **Admin** → **Pengaturan** → **Backup/Restore Database** → klik **Backup**.
Simpan juga salinan berkas backup di flashdisk atau Google Drive.

## 2. Jalankan update

1. Klik **Start**, ketik `cmd`, klik kanan **Command Prompt** → **Run as administrator**.
2. Ketik perintah ini satu per satu, tekan **Enter** setiap baris:

```
cd C:\eRaporSMK\dataweb
git stash
git pull origin main
php artisan app:update
```

   `php artisan app:update` sudah termasuk **migrate** (perubahan tabel database) dan bersih-bersih cache, jadi tidak
   perlu menjalankan `php artisan migrate` sendiri. Tunggu sampai muncul kembali `C:\eRaporSMK\dataweb>`.
3. Buka e-Rapor di browser, tekan **Ctrl + F5**.

Selesai. Lakukan langkah 1–2 setiap kali ada pembaruan.

---

## Pengaman data saat update

`php artisan app:update` melindungi database secara otomatis:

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
Perintah tersebut hanya untuk instalasi baru dan bisa mengosongkan database.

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
