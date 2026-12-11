<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Backup database PostgreSQL TANPA pg_dump (murni PHP lewat PDO).
 *
 * Kenapa: backup bawaan (spatie/laravel-backup) menjalankan program pg_dump lewat proc_open. Banyak server Linux
 * (mis. aaPanel) mematikan proc_open untuk PHP-FPM, dan di Windows pg_dump kadang tak ditemukan → tombol Backup gagal.
 * Kelas ini menyusun berkas SQL setara `pg_dump` format plain:
 *   SET … → CREATE SCHEMA → CREATE SEQUENCE → CREATE TABLE → COPY data → PRIMARY KEY/UNIQUE/CHECK → INDEX →
 *   FOREIGN KEY → VIEW → setval sequence.
 * Hasilnya dibungkus ZIP dengan susunan sama seperti spatie (`db-dumps/postgresql-{db}.sql`), jadi tampil di daftar
 * backup yang sama dan tetap bisa di-restore dengan psql.
 */
class DumpPostgres
{
    private const SKEMA_SISTEM = "('pg_catalog', 'information_schema')";

    /** Buat ZIP backup di $folderZip (path absolut). Mengembalikan path ZIP + ringkasan. */
    public function backupZip(string $folderZip): array
    {
        $db = DB::connection()->getDatabaseName();
        $sementara = storage_path('app/backup-temp');
        if (!is_dir($sementara)) {
            mkdir($sementara, 0775, true);
        }
        $sql = $sementara.'/postgresql-'.$db.'-'.Str::random(6).'.sql';
        try {
            $ringkas = $this->tulisSql($sql);
            if (!is_dir($folderZip)) {
                mkdir($folderZip, 0775, true);
            }
            $zipPath = rtrim($folderZip, '/\\').'/'.now()->format('Y-m-d-H-i-s').'.zip';
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Berkas ZIP backup tidak bisa dibuat di '.$folderZip);
            }
            $zip->addFile($sql, 'db-dumps/postgresql-'.$db.'.sql');
            $zip->close();
            return $ringkas + ['zip' => $zipPath, 'ukuran' => filesize($zipPath)];
        } finally {
            @unlink($sql);
        }
    }

    /** Tulis dump SQL lengkap ke $path. */
    public function tulisSql(string $path): array
    {
        $f = fopen($path, 'wb');
        if (!$f) {
            throw new RuntimeException('Tidak bisa menulis '.$path);
        }
        $pdo = DB::connection()->getPdo();
        $jumlahBaris = 0;
        // Sama dengan pg_dump: search_path kosong supaya definisi view/default/index ditulis lengkap dengan nama skema
        // (berkas memasang search_path kosong juga saat di-restore).
        $searchPathAsli = DB::selectOne("select current_setting('search_path') as s")->s;
        DB::statement("select set_config('search_path', '', false)");
        try {
            $tulis = fn (string $t) => fwrite($f, $t);
            $tulis("--\n-- Backup database ".DB::connection()->getDatabaseName().' — dibuat e-Rapor (DumpPostgres) '.now()->format('Y-m-d H:i:s')."\n--\n\n");
            $tulis("SET statement_timeout = 0;\nSET lock_timeout = 0;\nSET client_encoding = 'UTF8';\nSET standard_conforming_strings = on;\n");
            $tulis("SELECT pg_catalog.set_config('search_path', '', false);\nSET check_function_bodies = false;\nSET client_min_messages = warning;\n\n");

            foreach (DB::select("select quote_ident(nspname) as nama from pg_namespace where nspname not in ".self::SKEMA_SISTEM." and nspname not like 'pg\\_%' and nspname <> 'public' order by nspname") as $s) {
                $tulis("CREATE SCHEMA IF NOT EXISTS {$s->nama};\n");
            }
            $tulis("\n");

            // Sequence biasa (serial). Sequence milik kolom IDENTITY dibuat otomatis oleh CREATE TABLE.
            $sequence = DB::select("
                select quote_ident(s.schemaname)||'.'||quote_ident(s.sequencename) as nama, s.data_type, s.start_value,
                       s.min_value, s.max_value, s.increment_by, s.cycle, s.cache_size, s.last_value
                from pg_sequences s
                where s.schemaname not in ".self::SKEMA_SISTEM."
                  and not exists (
                      select 1 from pg_depend d
                      join pg_class c on c.oid = d.objid
                      join pg_namespace n on n.oid = c.relnamespace
                      where d.deptype = 'i' and c.relname = s.sequencename and n.nspname = s.schemaname)
                order by 1");
            foreach ($sequence as $q) {
                $tulis("CREATE SEQUENCE {$q->nama} AS {$q->data_type} START WITH {$q->start_value} INCREMENT BY {$q->increment_by} MINVALUE {$q->min_value} MAXVALUE {$q->max_value} CACHE {$q->cache_size}".($q->cycle ? ' CYCLE' : '').";\n");
            }
            $tulis("\n");

            $tabel = DB::select("
                select c.oid, quote_ident(n.nspname)||'.'||quote_ident(c.relname) as nama
                from pg_class c join pg_namespace n on n.oid = c.relnamespace
                where c.relkind = 'r' and n.nspname not in ".self::SKEMA_SISTEM." and n.nspname not like 'pg\\_%'
                order by n.nspname, c.relname");
            $identitas = [];
            foreach ($tabel as $t) {
                $kolom = DB::select("
                    select quote_ident(a.attname) as nama, format_type(a.atttypid, a.atttypmod) as tipe, a.attnotnull,
                           pg_get_expr(d.adbin, d.adrelid) as bawaan, a.attidentity, a.attgenerated,
                           case when a.attcollation <> 0 and a.attcollation <> ty.typcollation
                                then quote_ident(cn.nspname)||'.'||quote_ident(co.collname) end as kolasi
                    from pg_attribute a
                    join pg_type ty on ty.oid = a.atttypid
                    left join pg_attrdef d on d.adrelid = a.attrelid and d.adnum = a.attnum
                    left join pg_collation co on co.oid = a.attcollation
                    left join pg_namespace cn on cn.oid = co.collnamespace
                    where a.attrelid = ? and a.attnum > 0 and not a.attisdropped
                    order by a.attnum", [$t->oid]);
                $definisi = [];
                $salin = [];
                foreach ($kolom as $k) {
                    $baris = "    {$k->nama} {$k->tipe}".($k->kolasi ? " COLLATE {$k->kolasi}" : '');
                    if ($k->attgenerated === 's') {
                        $baris .= " GENERATED ALWAYS AS ({$k->bawaan}) STORED";
                    } else {
                        if ($k->attidentity === 'a' || $k->attidentity === 'd') {
                            $baris .= ' GENERATED '.($k->attidentity === 'a' ? 'ALWAYS' : 'BY DEFAULT').' AS IDENTITY';
                            $identitas[] = [$t->nama, $k->nama];
                        } elseif ($k->bawaan !== null) {
                            $baris .= " DEFAULT {$k->bawaan}";
                        }
                        $salin[] = $k->nama;
                    }
                    if ($k->attnotnull) {
                        $baris .= ' NOT NULL';
                    }
                    $definisi[] = $baris;
                }
                $tulis("CREATE TABLE {$t->nama} (\n".implode(",\n", $definisi)."\n);\n\n");

                // Data: format teks COPY (sama dengan pg_dump), dibaca psql langsung.
                $daftar = implode(', ', $salin);
                // PDO memasang nullAs di dalam E'…' → backslash harus ganda supaya NULL tertulis \N (bawaan COPY).
                $isi = $pdo->pgsqlCopyToArray($t->nama, "\t", '\\\\N', $daftar);
                if ($isi === false) {
                    throw new RuntimeException("Gagal membaca data {$t->nama}");
                }
                if ($isi) {
                    $tulis("COPY {$t->nama} ({$daftar}) FROM stdin;\n");
                    foreach ($isi as $b) {
                        $tulis($b);
                    }
                    $tulis("\\.\n\n");
                    $jumlahBaris += count($isi);
                }
                unset($isi);
            }

            $batasan = fn (string $jenis) => DB::select("
                select quote_ident(n.nspname)||'.'||quote_ident(c.relname) as tabel, quote_ident(k.conname) as nama,
                       pg_get_constraintdef(k.oid) as def
                from pg_constraint k
                join pg_class c on c.oid = k.conrelid
                join pg_namespace n on n.oid = c.relnamespace
                where c.relkind = 'r' and n.nspname not in ".self::SKEMA_SISTEM." and k.contype {$jenis}
                order by 1, 2");
            foreach ($batasan("in ('p', 'u', 'c', 'x')") as $k) {
                $tulis("ALTER TABLE ONLY {$k->tabel} ADD CONSTRAINT {$k->nama} {$k->def};\n");
            }
            $tulis("\n");
            $indeks = DB::select("
                select pg_get_indexdef(i.indexrelid) as def
                from pg_index i
                join pg_class c on c.oid = i.indrelid
                join pg_namespace n on n.oid = c.relnamespace
                where c.relkind = 'r' and n.nspname not in ".self::SKEMA_SISTEM." and n.nspname not like 'pg\\_%'
                  and not exists (select 1 from pg_constraint k where k.conindid = i.indexrelid and k.conrelid = i.indrelid and k.contype in ('p', 'u', 'x'))
                order by 1");
            foreach ($indeks as $x) {
                $tulis($x->def.";\n");
            }
            $tulis("\n");
            foreach ($batasan("= 'f'") as $k) {
                $tulis("ALTER TABLE ONLY {$k->tabel} ADD CONSTRAINT {$k->nama} {$k->def};\n");
            }
            $tulis("\n");

            // View dibuat setelah semua tabel; urutan oid = urutan pembuatan (view yang memakai view lain dibuat belakangan).
            $view = DB::select("
                select quote_ident(n.nspname)||'.'||quote_ident(c.relname) as nama, pg_get_viewdef(c.oid) as def, c.relkind
                from pg_class c join pg_namespace n on n.oid = c.relnamespace
                where c.relkind in ('v', 'm') and n.nspname not in ".self::SKEMA_SISTEM." and n.nspname not like 'pg\\_%'
                order by c.oid");
            foreach ($view as $v) {
                $tulis('CREATE '.($v->relkind === 'm' ? 'MATERIALIZED ' : '')."VIEW {$v->nama} AS\n".rtrim($v->def, "; \n").";\n\n");
            }

            // Sequence serial milik kolom tabel (OWNED BY) — ikut terhapus bila tabelnya dihapus, sama dengan aslinya.
            $milik = DB::select("
                select quote_ident(sn.nspname)||'.'||quote_ident(s.relname) as seq,
                       quote_ident(tn.nspname)||'.'||quote_ident(t.relname)||'.'||quote_ident(a.attname) as kolom
                from pg_depend d
                join pg_class s on s.oid = d.objid and s.relkind = 'S'
                join pg_namespace sn on sn.oid = s.relnamespace
                join pg_class t on t.oid = d.refobjid
                join pg_namespace tn on tn.oid = t.relnamespace
                join pg_attribute a on a.attrelid = d.refobjid and a.attnum = d.refobjsubid
                where d.deptype = 'a' and d.classid = 'pg_class'::regclass
                order by 1");
            foreach ($milik as $m) {
                $tulis("ALTER SEQUENCE {$m->seq} OWNED BY {$m->kolom};\n");
            }
            foreach ($sequence as $q) {
                if ($q->last_value !== null) {
                    $tulis("SELECT pg_catalog.setval('{$this->literal($q->nama)}', {$q->last_value}, true);\n");
                }
            }
            foreach ($identitas as [$t, $k]) {
                $tulis("SELECT pg_catalog.setval(pg_get_serial_sequence('{$this->literal($t)}', '{$this->literal(trim($k, '"'))}'), COALESCE((SELECT max({$k}) FROM {$t}), 1), (SELECT max({$k}) IS NOT NULL FROM {$t}));\n");
            }
            $tulis("\n-- selesai\n");
        } finally {
            fclose($f);
            DB::statement("select set_config('search_path', ?, false)", [$searchPathAsli]);
        }
        return ['tabel' => count($tabel), 'view' => count($view), 'baris' => $jumlahBaris];
    }

    private function literal(string $teks): string
    {
        return str_replace("'", "''", $teks);
    }
}
