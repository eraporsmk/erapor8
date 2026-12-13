# Panduan Update e-Rapor SMK di Windows (dari GitHub)

Untuk e-Rapor yang dipasang dengan installer Windows, di folder `C:\eRaporSMK\dataweb`.

---

## 1. Backup dulu

Login sebagai **Admin** → **Pengaturan** → **Backup/Restore Database** → klik **Backup**.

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
