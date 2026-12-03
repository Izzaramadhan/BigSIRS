<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Support\BasicDataAndRegionMigrationSafeguard;
use App\Support\DeletedMarker;
use App\Support\LegacyAccess;
use App\Support\SimrsBasicDataAndRegionBackupImporter;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class BasicDataAndRegionMigrationSafeguardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('simrs.legacy_enabled', false);
        LegacyAccess::clearCache();
    }

    protected function tearDown(): void
    {
        LegacyAccess::clearCache();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_it_aborts_before_copying_or_dropping_when_educations_collides_with_preexisting_ref_pendidikan(): void
    {
        $migrator = $this->runMigrationsBeforeZeroZeroFive();
        $now = '2026-12-01 10:00:00';

        DB::table('educations')->insert([
            [
                'id' => 1,
                'name' => 'Diploma IV Keperawatan',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 99,
                'name' => 'Doktor Terapan',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
        ]);

        Schema::create('ref_pendidikan', function (Blueprint $table): void {
            $table->id();
            $table->string('pendidikan', 50);
            $table->string('status', 2)->default('1');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
            $table->integer('id_user')->default(0);
        });

        DB::table('ref_pendidikan')->insert([
            'id' => 1,
            'pendidikan' => 'SD',
            'status' => '1',
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            'id_user' => 1,
        ]);

        try {
            $this->runZeroZeroFiveMigration($migrator);
            $this->fail('Migrasi seharusnya gagal ketika educations bentrok ID dengan ref_pendidikan.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('educations -> ref_pendidikan', $exception->getMessage());
            $this->assertStringContainsString('1', $exception->getMessage());
        }

        // Tabel sumber maupun baris non-bentrok tetap utuh; tabel target baru belum dibuat.
        $this->assertTrue(Schema::hasTable('educations'));
        $this->assertFalse(Schema::hasTable('ref_pekerjaan'));
        $this->assertSame('Diploma IV Keperawatan', DB::table('educations')->where('id', 1)->value('name'));
        $this->assertSame('Doktor Terapan', DB::table('educations')->where('id', 99)->value('name'));
        $this->assertSame('SD', DB::table('ref_pendidikan')->where('id', 1)->value('pendidikan'));
        $this->assertNull(DB::table('ref_pendidikan')->where('id', 99)->first());
    }

    public function test_it_aborts_on_hierarchy_cycle_or_orphan_before_copying_or_dropping(): void
    {
        $migrator = $this->runMigrationsBeforeZeroZeroFive();
        $now = '2026-12-01 10:00:00';

        DB::table('activity_types')->insert([
            [
                'id' => 1,
                'parent_id' => 2,
                'name' => 'A',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 2,
                'parent_id' => 1,
                'name' => 'B',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
        ]);

        try {
            $this->runZeroZeroFiveMigration($migrator);
            $this->fail('Migrasi seharusnya gagal ketika activity_types memiliki siklus parent_id.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('activity_types.parent_id', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('activity_types'));
        $this->assertTrue(Schema::hasTable('educations'));
        $this->assertFalse(Schema::hasTable('ref_jenis_kegiatan'));
    }

    public function test_it_aborts_on_secondary_unique_constraint_collision_before_copying(): void
    {
        $migrator = $this->runMigrationsBeforeZeroZeroFive();
        $now = '2026-12-01 10:00:00';

        DB::table('follow_up_handlings')->insert([
            'id' => 10,
            'code' => 'K-01',
            'name' => 'Pulang Sembuh',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        Schema::create('ref_penanganan_lanjutan', function (Blueprint $table): void {
            $table->id();
            $table->string('kode', 10)->nullable()->unique();
            $table->string('nama', 250);
            $table->integer('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
            $table->integer('id_user')->default(0);
            $table->integer('kode_inacbg')->nullable();
        });

        DB::table('ref_penanganan_lanjutan')->insert([
            'id' => 99,
            'kode' => 'K-01',
            'nama' => 'Sembuh Existing',
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            'id_user' => 0,
            'kode_inacbg' => null,
        ]);

        try {
            $this->runZeroZeroFiveMigration($migrator);
            $this->fail('Migrasi seharusnya gagal ketika indeks unik sekunder target bentrok.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('follow_up_handlings -> ref_penanganan_lanjutan', $exception->getMessage());
            $this->assertStringContainsString('benturan indeks unik', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('follow_up_handlings'));
        $this->assertNull(DB::table('ref_penanganan_lanjutan')->where('id', 10)->first());
    }

    public function test_pre_drop_verification_rejects_missing_target_rows_value_drift_and_broken_relations(): void
    {
        $this->runMigrationsBeforeZeroZeroFive();
        $now = '2026-12-01 10:00:00';

        DB::table('educations')->insert([
            'id' => 10,
            'name' => 'Sarjana',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        DB::table('provinces')->insert([
            'id' => 11,
            'name' => 'ACEH',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('regencies')->insert([
            'id' => 1101,
            'province_id' => 11,
            'name' => 'KABUPATEN SIMEULUE',
            'code' => '1101',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        DB::table('districts')->insert([
            'id' => 110101,
            'regency_id' => 1101,
            'name' => 'TEUPAH SELATAN',
            'code' => '110101',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        DB::table('villages')->insert([
            'id' => 1001,
            'district_id' => 110101,
            'name' => 'LATIUNG',
            'code' => '1101010011',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        DB::table('employees')->insert([
            'id' => 500,
            'code' => '19990101',
            'name' => 'Budi Santoso',
            'province_id' => '11',
            'regency_id' => '1101',
            'district_id' => '110101',
            'village_id' => '1001',
            'education_id' => 10,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $migration = require database_path('migrations/2026_12_02_000005_refactor_basic_data_and_region_tables_to_simrs_schema.php');
        $createTables = Closure::bind(fn () => $this->createSimrsTables(), $migration, $migration);
        $createTables();

        $safeguard = new BasicDataAndRegionMigrationSafeguard;
        $safeguard->copyAllTablesWithoutIgnoring();
        $safeguard->verifyMigratedRowsAndRelations();

        // 1) Simulasikan baris target terhapus/terlewat sebelum tabel sumber dihapus.
        DB::table('ref_pendidikan')->where('id', 10)->delete();

        try {
            $safeguard->verifyMigratedRowsAndRelations();
            $this->fail('Verifikasi seharusnya gagal ketika baris target hilang.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('educations -> ref_pendidikan', $exception->getMessage());
            $this->assertStringContainsString('employees.education_id', $exception->getMessage());
        }

        // 2) Simulasikan nilai kolom target tidak cocok dengan sumber.
        DB::table('ref_pendidikan')->insert([
            'id' => 10,
            'pendidikan' => 'SD Berbeda',
            'status' => '1',
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            'id_user' => 0,
        ]);

        try {
            $safeguard->verifyMigratedRowsAndRelations();
            $this->fail('Verifikasi seharusnya gagal ketika nilai kolom target berbeda.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('gagal verifikasi paritas baris', $exception->getMessage());
        }

        // 3) Pulihkan ref_pendidikan, lalu putuskan relasi employees.village_id.
        DB::table('ref_pendidikan')->where('id', 10)->update(['pendidikan' => 'Sarjana']);
        DB::table('employees')->where('id', 500)->update(['village_id' => '999999']);

        try {
            $safeguard->verifyMigratedRowsAndRelations();
            $this->fail('Verifikasi seharusnya gagal ketika relasi employees.village_id rusak.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('employees.village_id -> ref_kelurahan.id', $exception->getMessage());
        }

        // 4) Pulihkan employees.village_id, lalu putuskan relasi ref_kabupaten.id_provinsi.
        DB::table('employees')->where('id', 500)->update(['village_id' => '1001']);
        DB::table('ref_kabupaten')->where('id', '1101')->update(['id_provinsi' => '99']);

        try {
            $safeguard->verifyMigratedRowsAndRelations();
            $this->fail('Verifikasi seharusnya gagal ketika relasi ref_kabupaten.id_provinsi rusak.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ref_kabupaten.id_provinsi -> ref_provinsi.id', $exception->getMessage());
        }
    }

    public function test_it_aborts_when_regencies_collides_with_preexisting_ref_kabupaten(): void
    {
        $migrator = $this->runMigrationsBeforeZeroZeroFive();
        $now = '2026-12-01 10:00:00';

        DB::table('provinces')->insert([
            'id' => 11,
            'name' => 'ACEH',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('regencies')->insert([
            'id' => 1101,
            'province_id' => 11,
            'name' => 'KABUPATEN BARU LARAVEL',
            'code' => '1101',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        Schema::create('ref_kabupaten', function (Blueprint $table): void {
            $table->string('id', 20)->primary();
            $table->string('id_provinsi', 16)->index();
            $table->string('nama', 255);
            $table->string('kode_kabupaten', 50)->default('');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
            $table->integer('id_user')->default(0);
            $table->integer('status')->default(1);
        });

        DB::table('ref_kabupaten')->insert([
            'id' => '1101',
            'id_provinsi' => '11',
            'nama' => 'KABUPATEN SIMEULUE',
            'kode_kabupaten' => '',
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            'id_user' => 0,
            'status' => 1,
        ]);

        try {
            $this->runZeroZeroFiveMigration($migrator);
            $this->fail('Migrasi seharusnya gagal ketika regencies bentrok ID dengan ref_kabupaten.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('regencies -> ref_kabupaten', $exception->getMessage());
            $this->assertStringContainsString('1101', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('regencies'));
        $this->assertSame('KABUPATEN BARU LARAVEL', DB::table('regencies')->where('id', 1101)->value('name'));
    }

    public function test_it_merges_disjoint_and_identical_preexisting_ref_rows_cleanly_and_drops_source_tables(): void
    {
        $migrator = $this->runMigrationsBeforeZeroZeroFive();
        $now = '2026-12-01 10:00:00';

        DB::table('educations')->insert([
            [
                'id' => 1,
                'name' => 'SD',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 15,
                'name' => 'Profesi Dokter',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
        ]);

        Schema::create('ref_pendidikan', function (Blueprint $table): void {
            $table->id();
            $table->string('pendidikan', 50);
            $table->string('status', 2)->default('1');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
            $table->integer('id_user')->default(0);
        });

        DB::table('ref_pendidikan')->insert([
            [
                'id' => 1,
                'pendidikan' => 'SD',
                'status' => '1',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
                'id_user' => 9,
            ],
            [
                'id' => 2,
                'pendidikan' => 'SMP Existing',
                'status' => '1',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
                'id_user' => 9,
            ],
        ]);

        $this->runZeroZeroFiveMigration($migrator);

        $this->assertFalse(Schema::hasTable('educations'));
        $this->assertSame('SD', DB::table('ref_pendidikan')->where('id', 1)->value('pendidikan'));
        $this->assertSame('SMP Existing', DB::table('ref_pendidikan')->where('id', 2)->value('pendidikan'));
        $this->assertSame('Profesi Dokter', DB::table('ref_pendidikan')->where('id', 15)->value('pendidikan'));
    }

    public function test_it_aborts_when_educations_collides_with_imported_simrs_backup_ref_pendidikan(): void
    {
        $sqlPath = base_path('../database/backup_db_simrs_masking-202609101406.sql');
        $this->assertFileExists($sqlPath);

        $migrator = $this->runMigrationsBeforeZeroZeroFive();
        $now = '2026-12-01 10:00:00';

        Schema::create('ref_pendidikan', function (Blueprint $table): void {
            $table->id();
            $table->string('pendidikan', 50);
            $table->string('status', 2)->default('1');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
            $table->integer('id_user')->default(0);
        });

        app(SimrsBasicDataAndRegionBackupImporter::class)->importFromSqlFile(
            $sqlPath,
            null,
            ['ref_pendidikan'],
        );

        DB::table('educations')->insert([
            [
                'id' => 1,
                'name' => 'Pendidikan Lokal Bentrok',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 999,
                'name' => 'Pendidikan Baru Lokal',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
        ]);

        try {
            $this->runZeroZeroFiveMigration($migrator);
            $this->fail('Migrasi seharusnya gagal ketika educations bentrok ID dengan ref_pendidikan hasil impor backup.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('educations -> ref_pendidikan', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('educations'));
        $this->assertSame('Pendidikan Lokal Bentrok', DB::table('educations')->where('id', 1)->value('name'));
        $this->assertSame('Pendidikan Baru Lokal', DB::table('educations')->where('id', 999)->value('name'));
        $this->assertNull(DB::table('ref_pendidikan')->where('id', 999)->first());
    }

    public function test_it_handles_non_nullable_timestamps_when_merging_into_preexisting_target_table(): void
    {
        $migrator = $this->runMigrationsBeforeZeroZeroFive();

        Schema::create('ref_pendidikan', function (Blueprint $table): void {
            $table->id();
            $table->string('pendidikan', 50);
            $table->string('status', 2)->default('1');
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->default(DeletedMarker::ACTIVE_DATETIME)->index();
            $table->integer('id_user')->default(0);
        });

        DB::table('educations')->insert([
            'id' => 50,
            'name' => 'Spesialis II',
            'is_active' => true,
            'created_at' => null,
            'updated_at' => null,
            'deleted_at' => null,
        ]);

        $this->runZeroZeroFiveMigration($migrator);

        $this->assertFalse(Schema::hasTable('educations'));
        $row = DB::table('ref_pendidikan')->where('id', 50)->first();
        $this->assertNotNull($row);
        $this->assertSame('Spesialis II', $row->pendidikan);
        $this->assertNotNull($row->created_at);
        $this->assertNotNull($row->updated_at);
    }

    private function runMigrationsBeforeZeroZeroFive(): object
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $preUpgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name < '2026_12_02_000005',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($preUpgradeFiles);

        return $migrator;
    }

    private function runZeroZeroFiveMigration(object $migrator): void
    {
        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $targetFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name === '2026_12_02_000005_refactor_basic_data_and_region_tables_to_simrs_schema',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($targetFiles);
    }
}
