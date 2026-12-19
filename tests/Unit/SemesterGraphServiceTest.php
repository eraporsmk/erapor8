<?php

namespace Tests\Unit;

use App\Services\SemesterGraphService;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use PHPUnit\Framework\TestCase;

class SemesterGraphServiceTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->capsule = new Capsule();
        $this->capsule->addConnection([
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $this->capsule->setAsGlobal();

        $schema = $this->capsule->getConnection()->getSchemaBuilder();
        $schema->create('sekolah', function (Blueprint $t) {
            $t->string('sekolah_id')->primary();
            $t->string('nama');
        });
        $schema->create('guru', function (Blueprint $t) {
            $t->string('guru_id')->primary();
            $t->string('sekolah_id');
            $t->string('nama');
        });
        $schema->create('peserta_didik', function (Blueprint $t) {
            $t->string('peserta_didik_id')->primary();
            $t->string('sekolah_id');
            $t->string('nama');
        });
        $schema->create('users', function (Blueprint $t) {
            $t->string('user_id')->primary();
            $t->string('email')->unique();
            $t->string('password');
        });
        $schema->create('rombongan_belajar', function (Blueprint $t) {
            $t->string('rombongan_belajar_id')->primary();
            $t->string('sekolah_id');
            $t->string('semester_id');
            $t->string('guru_id')->nullable();
            $t->string('nama');
            $t->foreign('sekolah_id')->references('sekolah_id')->on('sekolah');
        });
        $schema->create('pembelajaran', function (Blueprint $t) {
            $t->string('pembelajaran_id')->primary();
            $t->string('sekolah_id');
            $t->string('semester_id');
            $t->string('rombongan_belajar_id');
            $t->string('guru_id')->nullable();
            $t->string('nama_mata_pelajaran');
            $t->foreign('rombongan_belajar_id')->references('rombongan_belajar_id')->on('rombongan_belajar');
        });
        $schema->create('anggota_rombel', function (Blueprint $t) {
            $t->string('anggota_rombel_id')->primary();
            $t->string('sekolah_id');
            $t->string('semester_id');
            $t->string('rombongan_belajar_id');
            $t->string('peserta_didik_id');
            $t->foreign('rombongan_belajar_id')->references('rombongan_belajar_id')->on('rombongan_belajar');
            $t->foreign('peserta_didik_id')->references('peserta_didik_id')->on('peserta_didik');
        });
        $schema->create('nilai_akhir', function (Blueprint $t) {
            $t->string('nilai_akhir_id')->primary();
            $t->string('sekolah_id');
            $t->string('anggota_rombel_id');
            $t->string('pembelajaran_id');
            $t->integer('nilai');
            $t->foreign('anggota_rombel_id')->references('anggota_rombel_id')->on('anggota_rombel');
            $t->foreign('pembelajaran_id')->references('pembelajaran_id')->on('pembelajaran');
        });
        $schema->create('kasek', function (Blueprint $t) {
            $t->string('kasek_id')->primary();
            $t->string('sekolah_id');
            $t->string('guru_id');
            $t->string('semester_id');
        });
        $schema->create('settings', function (Blueprint $t) {
            $t->increments('id');
            $t->string('key');
            $t->text('value')->nullable();
            $t->string('sekolah_id')->nullable();
            $t->string('semester_id')->nullable();
        });
    }

    public function test_extracts_and_restores_single_semester_without_touching_other_semesters_or_global_settings(): void
    {
        $conn = $this->capsule->getConnection();

        $conn->table('sekolah')->insert(['sekolah_id' => 'sch-1', 'nama' => 'SMK Negeri 1']);
        $conn->table('guru')->insert(['guru_id' => 'g-1', 'sekolah_id' => 'sch-1', 'nama' => 'Guru Satu']);
        $conn->table('peserta_didik')->insert([
            ['peserta_didik_id' => 'pd-20252', 'sekolah_id' => 'sch-1', 'nama' => 'Siswa Lama'],
            ['peserta_didik_id' => 'pd-20261', 'sekolah_id' => 'sch-1', 'nama' => 'Siswa Aktif'],
        ]);
        $conn->table('users')->insert([
            'user_id' => 'u-1',
            'email' => 'admin@smk.sch.id',
            'password' => 'original-hash',
        ]);

        // Semester 20252 (target backup)
        $conn->table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'rb-20252',
            'sekolah_id' => 'sch-1',
            'semester_id' => '20252',
            'guru_id' => 'g-1',
            'nama' => 'XII RPL 1',
        ]);
        $conn->table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-20252',
            'sekolah_id' => 'sch-1',
            'semester_id' => '20252',
            'rombongan_belajar_id' => 'rb-20252',
            'guru_id' => 'g-1',
            'nama_mata_pelajaran' => 'Matematika',
        ]);
        $conn->table('anggota_rombel')->insert([
            'anggota_rombel_id' => 'ar-20252',
            'sekolah_id' => 'sch-1',
            'semester_id' => '20252',
            'rombongan_belajar_id' => 'rb-20252',
            'peserta_didik_id' => 'pd-20252',
        ]);
        $conn->table('nilai_akhir')->insert([
            'nilai_akhir_id' => 'na-20252',
            'sekolah_id' => 'sch-1',
            'anggota_rombel_id' => 'ar-20252',
            'pembelajaran_id' => 'pb-20252',
            'nilai' => 88,
        ]);
        $conn->table('kasek')->insert([
            'kasek_id' => 'ks-20252',
            'sekolah_id' => 'sch-1',
            'guru_id' => 'g-1',
            'semester_id' => '20252',
        ]);
        $conn->table('settings')->insert([
            ['key' => 'google_client_id', 'value' => 'old-client-id', 'sekolah_id' => null, 'semester_id' => null],
            ['key' => 'tanggal_rapor', 'value' => '2026-06-20', 'sekolah_id' => 'sch-1', 'semester_id' => '20252'],
        ]);

        // Semester 20261 (active semester that must remain untouched)
        $conn->table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'rb-20261',
            'sekolah_id' => 'sch-1',
            'semester_id' => '20261',
            'guru_id' => 'g-1',
            'nama' => 'X RPL 1',
        ]);
        $conn->table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-20261',
            'sekolah_id' => 'sch-1',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'rb-20261',
            'guru_id' => 'g-1',
            'nama_mata_pelajaran' => 'Informatika',
        ]);
        $conn->table('anggota_rombel')->insert([
            'anggota_rombel_id' => 'ar-20261',
            'sekolah_id' => 'sch-1',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'rb-20261',
            'peserta_didik_id' => 'pd-20261',
        ]);
        $conn->table('nilai_akhir')->insert([
            'nilai_akhir_id' => 'na-20261',
            'sekolah_id' => 'sch-1',
            'anggota_rombel_id' => 'ar-20261',
            'pembelajaran_id' => 'pb-20261',
            'nilai' => 95,
        ]);

        $service = new SemesterGraphService();
        $bundle = $service->extractBundleData($conn, ['20252']);

        $this->assertCount(1, $bundle['semester']['rombongan_belajar']);
        $this->assertCount(1, $bundle['semester']['nilai_akhir']);
        $this->assertCount(1, $bundle['semester']['settings']);
        $this->assertCount(1, $bundle['master']['peserta_didik']);

        // Simulate data loss on 20252 + missing master pd-20252 + updated global config/user password
        $conn->table('nilai_akhir')->where('nilai_akhir_id', 'na-20252')->delete();
        $conn->table('anggota_rombel')->where('anggota_rombel_id', 'ar-20252')->delete();
        $conn->table('pembelajaran')->where('pembelajaran_id', 'pb-20252')->delete();
        $conn->table('rombongan_belajar')->where('rombongan_belajar_id', 'rb-20252')->delete();
        $conn->table('kasek')->where('semester_id', '20252')->delete();
        $conn->table('settings')->where('semester_id', '20252')->delete();
        $conn->table('peserta_didik')->where('peserta_didik_id', 'pd-20252')->delete();

        $conn->table('settings')->where('key', 'google_client_id')->update(['value' => 'new-client-id']);
        $conn->table('users')->where('user_id', 'u-1')->update(['password' => 'new-hash']);

        // Restore only 20252
        $service->applySemesterRestore($conn, ['20252'], $bundle);

        // 20252 restored completely including missing master
        $this->assertSame(88, (int) $conn->table('nilai_akhir')->where('nilai_akhir_id', 'na-20252')->value('nilai'));
        $this->assertSame('Siswa Lama', $conn->table('peserta_didik')->where('peserta_didik_id', 'pd-20252')->value('nama'));
        $this->assertSame('2026-06-20', $conn->table('settings')->where('semester_id', '20252')->where('key', 'tanggal_rapor')->value('value'));

        // 20261, global settings, and active users remain untouched
        $this->assertSame(95, (int) $conn->table('nilai_akhir')->where('nilai_akhir_id', 'na-20261')->value('nilai'));
        $this->assertSame('new-client-id', $conn->table('settings')->whereNull('semester_id')->where('key', 'google_client_id')->value('value'));
        $this->assertSame('new-hash', $conn->table('users')->where('user_id', 'u-1')->value('password'));
    }

    public function test_skips_users_with_duplicate_email_even_when_user_id_differs(): void
    {
        $capsule = new Capsule();
        $capsule->addConnection([
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $conn = $capsule->getConnection();
        $schema = $conn->getSchemaBuilder();
        $schema->create('users', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->string('sekolah_id');
            $table->string('email')->unique();
            $table->string('name');
            $table->string('password');
        });

        $conn->table('users')->insert([
            'user_id' => 'u-existing',
            'sekolah_id' => 'sch-1',
            'email' => 'guru@smk.sch.id',
            'name' => 'Guru Existing',
            'password' => 'existing-hash',
        ]);

        $bundle = [
            'master' => [
                'users' => [
                    [
                        'user_id' => 'u-backup-dup-email',
                        'sekolah_id' => 'sch-1',
                        'email' => 'guru@smk.sch.id',
                        'name' => 'Guru Backup',
                        'password' => 'backup-hash',
                    ],
                    [
                        'user_id' => 'u-backup-new',
                        'sekolah_id' => 'sch-1',
                        'email' => 'baru@smk.sch.id',
                        'name' => 'Guru Baru',
                        'password' => 'new-hash',
                    ],
                    [
                        'user_id' => 'u-backup-new-2',
                        'sekolah_id' => 'sch-1',
                        'email' => 'baru@smk.sch.id',
                        'name' => 'Guru Baru Duplikat',
                        'password' => 'dup-hash',
                    ],
                ],
            ],
            'semester' => [],
        ];

        $service = new SemesterGraphService();
        $service->applySemesterRestore($conn, ['20252'], $bundle);

        $this->assertSame(2, $conn->table('users')->count());
        $this->assertSame('existing-hash', $conn->table('users')->where('email', 'guru@smk.sch.id')->value('password'));
        $this->assertSame('u-backup-new', $conn->table('users')->where('email', 'baru@smk.sch.id')->value('user_id'));
    }
}
