<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\BackupDatabase;
use App\Services\RestoreDatabase;
use App\Exceptions\RestoreGagal;
use Throwable;

/**
 * Restore database dari berkas ZIP di folder backup (daftar yang sama dengan Pengaturan → Backup/Restore, termasuk
 * berkas yang diunggah di sana dan backup otomatis `app:update`).
 *
 * Pengaman (App\Services\RestoreDatabase): berkas diperiksa dulu tanpa menyentuh database, database sekarang dibackup,
 * penggantian isi berjalan dalam SATU transaksi — gagal di tengah jalan = dibatalkan, database tidak berubah.
 */
class RestoreBackup extends Command
{
    protected $signature = 'app:restore-backup
        {berkas? : Nama berkas backup (.zip). Kosongkan untuk memilih dari daftar}
        {--db-lewat : Jangan backup database yang sekarang sebelum restore (tidak disarankan)}
        {--uji : Uji restore saja: dijalankan penuh lalu DIBATALKAN, database tidak berubah}';

    protected $description = 'Restore database dari berkas ZIP backup (pilih dari daftar). Database sekarang dibackup dulu; gagal = dibatalkan otomatis. Opsi: --uji, --db-lewat';

    protected $help = <<<'TXT'
Memulihkan database dari berkas ZIP di folder backup: backup otomatis
`php artisan app:update`, tombol Backup di Pengaturan > Backup/Restore, berkas
yang diunggah di menu itu, dan backup "sebelum restore".
Folder: storage/app/private/<nama-aplikasi>/

  php artisan app:restore-backup              Pilih berkas dari daftar
  php artisan app:restore-backup NAMA.zip     Langsung berkas tertentu
  php artisan app:restore-backup --uji        Uji saja (jalan penuh lalu dibatalkan)
  php artisan app:restore-backup --db-lewat   Tanpa backup database sekarang

Urutan: periksa berkas -> backup database sekarang -> ganti isi database dalam
satu transaksi (gagal = dibatalkan, database tidak berubah) -> app:update.
SELURUH isi database diganti dengan isi berkas backup. Data yang dibuat setelah
backup itu hilang, kecuali dari backup "sebelum restore" yang dibuat otomatis.

Restore juga bisa dari halaman Pengaturan > Backup/Restore (tombol Restore).
TXT;

    public function handle(BackupDatabase $backup, RestoreDatabase $restore)
    {
        $daftar = $backup->daftar();
        if (!$daftar) {
            $this->error('Tidak ada berkas backup (.zip) di '.$backup->folder());
            $this->line('Salin/unggah berkas backup ke folder itu (atau lewat Pengaturan > Backup/Restore), lalu ulangi.');
            return self::FAILURE;
        }

        $berkas = $this->pilihBerkas($daftar, $backup->folder());
        if (!$berkas) {
            return self::FAILURE;
        }

        $this->info('Memeriksa berkas '.basename($berkas).' ...');
        try {
            $info = $restore->periksa($berkas);
        } catch (Throwable $e) {
            $this->tampilkanGagal($restore->jelaskan($e, 'periksa'));
            return self::FAILURE;
        }
        try {
            $server = $restore->server();
        } catch (Throwable $e) {
            $this->tampilkanGagal($restore->jelaskan($e, 'periksa'));
            return self::FAILURE;
        }
        $masalah = $restore->kecocokan($info, $server);
        $uji = (bool) $this->option('uji');

        $this->newLine();
        $this->line('<fg=red>'.str_repeat('=', 66).'</>');
        $this->line($uji
            ? '<fg=black;bg=yellow;options=bold> UJI RESTORE: dijalankan penuh lalu DIBATALKAN (database tidak berubah) </>'
            : '<fg=white;bg=red;options=bold> PERHATIAN: SELURUH DATABASE AKAN DIGANTI </>');
        $this->line('<fg=red>'.str_repeat('=', 66).'</>');
        $this->line(' Server   : PostgreSQL '.$server['versi'].' — database "'.$server['database'].'"');
        foreach ($masalah as $m) {
            $this->line(' <fg=red>TIDAK COCOK: '.$m.'</>');
        }
        $this->line(' Diganti  : '.$info['nama'].' ('.$this->ukuran($info['ukuran_zip']).')');
        $this->line(' Isi      : '.$info['tabel'].' tabel, '.number_format($info['baris'], 0, ',', '.').' baris data, dibuat '.$info['dibuat'].' ('.$info['pembuat'].')');
        $this->line(' Data yang dibuat SETELAH backup itu akan hilang.');
        $this->line($uji ? ' Tidak ada backup yang dibuat (uji tidak mengubah apa pun).' : ($this->option('db-lewat')
            ? ' <fg=yellow>Database sekarang TIDAK dibackup (--db-lewat).</>'
            : ' Database sekarang DIBACKUP dulu, supaya masih bisa dikembalikan.'));
        $this->line(' Gagal di tengah jalan = dibatalkan otomatis, database tidak berubah.');
        $this->line('<fg=red>'.str_repeat('=', 66).'</>');
        if ($masalah) {
            $this->error('Berkas ini tidak cocok dengan server database di atas, restore tidak dijalankan. Database TIDAK diubah.');
            return self::FAILURE;
        }
        if (!$this->confirm($uji ? 'Ketik "yes" untuk menjalankan uji restore' : 'Ketik "yes" untuk melanjutkan restore', false)) {
            $this->info('Restore dibatalkan, database tidak diubah.');
            return self::SUCCESS;
        }

        $tahapTerakhir = null;
        $persenTerakhir = -1;
        try {
            $hasil = $restore->jalankan($berkas, !$this->option('db-lewat'), function (string $tahap, int $persen, string $pesan) use (&$tahapTerakhir, &$persenTerakhir) {
                // Pembaruan persentase ("... 42%") cukup sesekali; pesan tahap selalu ditampilkan.
                if ($tahap === $tahapTerakhir && preg_match('/\.\.\. \d+%/', $pesan) && intdiv($persen, 6) === intdiv($persenTerakhir, 6)) {
                    return;
                }
                $tahapTerakhir = $tahap;
                $persenTerakhir = $persen;
                $this->line(sprintf('  [%3d%%] %s', $persen, $pesan));
            }, $uji);
        } catch (Throwable $e) {
            $this->tampilkanGagal($e instanceof RestoreGagal ? $e : $restore->jelaskan($e, 'impor'), $restore->cadangan);
            return self::FAILURE;
        }

        $this->newLine();
        if ($uji) {
            $this->info('UJI RESTORE BERHASIL dalam '.$hasil['durasi'].' detik: berkas ini aman untuk di-restore. Database TIDAK diubah.');
            $this->line('Restore sungguhan: php artisan app:restore-backup '.basename($berkas));
            return self::SUCCESS;
        }
        $this->info('RESTORE BERHASIL dalam '.$hasil['durasi'].' detik.');
        if (!$hasil['update_ok']) {
            $this->warn('Penyesuaian versi belum berhasil: '.$hasil['update_pesan']);
        }
        if ($hasil['cadangan']) {
            $this->line('Database sebelum restore tersimpan di: '.basename($hasil['cadangan']));
            $this->line('Kembalikan dengan: php artisan app:restore-backup '.basename($hasil['cadangan']).' --db-lewat');
        }
        $this->line('Semua pengguna perlu login ulang.');

        return self::SUCCESS;
    }

    /** Berkas dari argumen, atau dipilih dari daftar (terbaru di atas). */
    private function pilihBerkas(array $daftar, string $folder): ?string
    {
        if ($nama = $this->argument('berkas')) {
            $berkas = $folder.DIRECTORY_SEPARATOR.basename($nama);
            if (!is_file($berkas)) {
                $this->error('Berkas '.basename($nama).' tidak ditemukan di '.$folder);
                return null;
            }
            return $berkas;
        }
        $pilihan = [];
        foreach (array_slice($daftar, 0, 15) as $i => $f) {
            $pilihan[$i + 1] = $f['nama'].'  ('.date('d-m-Y H:i', $f['waktu']).', '.$this->ukuran($f['ukuran']).')  <- '.$f['asal'];
        }
        $dipilih = $this->choice('Pilih berkas backup yang akan dipulihkan (terbaru di atas)', $pilihan, 1);
        $nomor = array_search($dipilih, $pilihan, true);

        return $nomor === false ? null : $daftar[$nomor - 1]['path'];
    }

    /** Galat yang jelas: apa yang terjadi, apakah database berubah, apa yang perlu dilakukan, detail teknis. */
    private function tampilkanGagal(RestoreGagal $g, ?string $cadangan = null): void
    {
        $this->newLine();
        $this->line('<fg=white;bg=red;options=bold> '.$g->judul.' </>');
        $this->line(' '.$g->penjelasan);
        $this->line($g->berubah
            ? ' <fg=yellow>Database SUDAH diganti; hanya penyesuaian sesudahnya yang gagal.</>'
            : ' <fg=green>Database TIDAK berubah (dibatalkan otomatis).</>');
        if ($g->saran) {
            $this->newLine();
            $this->line(' Yang bisa dilakukan:');
            foreach ($g->saran as $i => $saran) {
                $this->line('  '.($i + 1).'. '.$saran);
            }
        }
        if ($cadangan) {
            $this->line(' Backup sebelum restore: '.basename($cadangan));
        }
        if ($g->teknis !== '') {
            $this->newLine();
            $this->line(' <fg=gray>Detail teknis:</>');
            foreach (explode("\n", $g->teknis) as $baris) {
                $this->line('  <fg=gray>'.$baris.'</>');
            }
        }
    }

    private function ukuran(int $byte): string
    {
        return number_format($byte / 1048576, 1, ',', '.').' MB';
    }
}
