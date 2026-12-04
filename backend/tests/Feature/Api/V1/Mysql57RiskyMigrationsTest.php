<?php

namespace Tests\Feature\Api\V1;

use App\Support\DeletedMarker;
use App\Support\LegacyAccess;
use App\Support\LegacyUserPermissionMapper;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Verifikasi migrasi berisiko tinggi secara langsung pada MySQL 5.7.44:
 * - Rename kolom & perubahan FK (`2026_09_29_034057`, `2026_10_06_034421`, `2026_10_10_164519`)
 * - Pembersihan/pemetaan data (`2026_10_14_140000`)
 * - Konsolidasi Data Dasar & Wilayah (`2026_12_02_000005`) dengan tabel terisi
 * - Pemulihan & rekonsiliasi izin/audit (`2026_12_02_000006`..`2026_12_03_000012`)
 */
class Mysql57RiskyMigrationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped(
                'Pengujian migrasi berisiko MySQL 5.7 memerlukan DB_CONNECTION=mysql (phpunit.mysql57.xml / service mysql57).'
            );
        }

        if (filter_var(env('REQUIRE_MYSQL_57', false), FILTER_VALIDATE_BOOLEAN)) {
            $version = (string) (DB::selectOne('SELECT VERSION() AS version')->version ?? '');
            $this->assertStringStartsWith(
                '5.7.',
                $version,
                "Expected MySQL 5.7.x when REQUIRE_MYSQL_57=1, got [{$version}]."
            );
        }

        Config::set('simrs.legacy_enabled', false);
        LegacyAccess::clearCache();
    }

    protected function tearDown(): void
    {
        Config::set('simrs.legacy_enabled', false);
        DB::purge('legacy');
        LegacyAccess::clearCache();
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    public function test_rename_column_fk_and_alter_migrations_succeed_with_populated_data_and_rollback_on_mysql_57(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();
        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);

        // 1. Jalankan sampai tepat sebelum 2026_10_06_034421_rename_cities_to_regencies_and_add_fields
        Schema::dropAllTables();
        $repository->createRepository();

        $beforeCitiesRename = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name < '2026_10_06_034421_rename_cities_to_regencies_and_add_fields',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($beforeCitiesRename);

        $now = '2026-12-01 08:00:00';
        $provinceId = DB::table('provinces')->insertGetId([
            'legacy_id' => '34',
            'name' => 'DI YOGYAKARTA',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $cityId = DB::table('cities')->insertGetId([
            'legacy_id' => '3471',
            'name' => 'KOTA YOGYAKARTA',
            'province_id' => $provinceId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $districtId = DB::table('districts')->insertGetId([
            'legacy_id' => '3471010',
            'name' => 'MANTRIJERON',
            'city_id' => $cityId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $empId = DB::table('employees')->insertGetId([
            'code' => 'EMP-57-CITY',
            'name' => 'Pegawai Migrasi Wilayah',
            'city_id' => '3471',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Jalankan 2026_10_06_034421 (rename cities -> regencies + drop/rename/re-add FK districts.regency_id + employees.regency_id).
        $citiesRenameFile = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name === '2026_10_06_034421_rename_cities_to_regencies_and_add_fields',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($citiesRenameFile);

        $this->assertFalse(Schema::hasTable('cities'));
        $this->assertTrue(Schema::hasTable('regencies'));
        $this->assertTrue(Schema::hasColumn('districts', 'regency_id'));
        $this->assertTrue(Schema::hasColumn('employees', 'regency_id'));
        $this->assertSame($cityId, (int) DB::table('districts')->where('id', $districtId)->value('regency_id'));
        $this->assertSame('3471', DB::table('employees')->where('id', $empId)->value('regency_id'));

        // Uji rollback `down()` migrasi rename FK pada MySQL 5.7, lalu terapkan ulang `up()`.
        $citiesMigration = require $allFiles['2026_10_06_034421_rename_cities_to_regencies_and_add_fields'];
        $citiesMigration->down();
        $this->assertTrue(Schema::hasTable('cities'));
        $this->assertTrue(Schema::hasColumn('districts', 'city_id'));
        $this->assertTrue(Schema::hasColumn('employees', 'city_id'));
        $this->assertContains('cities', array_column(Schema::getForeignKeys('districts'), 'foreign_table'));

        $citiesMigration->up();
        $this->assertTrue(Schema::hasTable('regencies'));
        $this->assertTrue(Schema::hasColumn('districts', 'regency_id'));
        $this->assertContains('regencies', array_column(Schema::getForeignKeys('districts'), 'foreign_table'));

        // 2. Uji renameColumn ICD-9-CM (`034057` & `102921`) dan change() tarif (`164519`) dengan baris terisi.
        $throughMappingFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name > '2026_10_06_034421_rename_cities_to_regencies_and_add_fields'
                && $name <= '2026_10_14_140000_fix_generic_medicines_and_medicine_mappings',
            ARRAY_FILTER_USE_BOTH,
        );

        // Sisipkan data generic_medicines yang mencakup pola pembersihan fallback `2026_10_14_140000`.
        $preCleanupFiles = array_filter(
            $throughMappingFiles,
            static fn (string $path, string $name): bool => $name < '2026_10_14_140000_fix_generic_medicines_and_medicine_mappings',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($preCleanupFiles);

        DB::table('generic_medicines')->insert([
            [
                'name' => 'Paracetamol',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'PERALATAN NON OBAT',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $cleanupFile = array_filter(
            $throughMappingFiles,
            static fn (string $path, string $name): bool => $name === '2026_10_14_140000_fix_generic_medicines_and_medicine_mappings',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($cleanupFile);

        $this->assertSame(1, DB::table('generic_medicines')->count());
        $this->assertSame('Paracetamol', DB::table('generic_medicines')->value('name'));
    }

    public function test_migration_000005_through_000012_succeed_with_populated_upgrade_data_on_mysql_57(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();
        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);

        Schema::dropAllTables();
        $repository->createRepository();

        $preUpgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name < '2026_12_02_000005',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($preUpgradeFiles);

        $now = '2026-12-01 10:00:00';
        $eduId = DB::table('educations')->insertGetId([
            'name' => 'Sarjana Kedokteran',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $posId = DB::table('positions')->insertGetId([
            'name' => 'Dokter Penanggung Jawab',
            'description' => 'Koordinator layanan',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $empId = DB::table('employees')->insertGetId([
            'code' => 'EMP-57-01',
            'name' => 'Pegawai Pra-000005',
            'education_id' => $eduId,
            'position_id' => $posId,
            'signature_path' => 'signatures/employees/emp-57.png',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $specId = DB::table('specializations')->insertGetId([
            'code' => 'SP-57',
            'name' => 'Spesialis Anak',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $docId = DB::table('doctors')->insertGetId([
            'employee_id' => $empId,
            'specialization_id' => $specId,
            'str_number' => 'STR-57-01',
            'sip_number' => 'SIP-57-01',
            'bpjs_dpjp_code' => 'DPJP-57',
            'signature_path' => 'signatures/doctors/doc-57.png',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Seed akun pra-000006 untuk menguji 000006..000012 langsung pada MySQL 5.7.
        DB::table('users')->insert([
            [
                'name' => 'Administrator',
                'username' => 'admin',
                'email' => 'admin@example.com',
                'password' => bcrypt('secret123'),
                'role' => 'admin',
                'permissions' => json_encode(['master-data.read', 'master-data.write', 'master-data.options', 'master-data.status', 'master-data.export'], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Extra Admin Ambigu',
                'username' => 'extra.admin.57',
                'email' => 'extra57@example.com',
                'password' => bcrypt('secret123'),
                'role' => 'admin',
                'permissions' => json_encode(['master-data.read', 'master-data.write'], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $upgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name >= '2026_12_02_000005',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($upgradeFiles);

        $this->assertFalse(Schema::hasTable('educations'));
        $this->assertFalse(Schema::hasTable('positions'));
        $this->assertTrue(Schema::hasTable('ref_pendidikan'));
        $this->assertTrue(Schema::hasTable('ref_jabatan'));

        $this->assertSame('Sarjana Kedokteran', DB::table('ref_pendidikan')->where('id', $eduId)->value('pendidikan'));
        $this->assertSame('Dokter Penanggung Jawab', DB::table('ref_jabatan')->where('id', $posId)->value('jabatan'));
        $this->assertSame(DeletedMarker::ACTIVE_DATETIME, DB::table('ref_pendidikan')->where('id', $eduId)->value('deleted_at'));
        $this->assertFalse(Schema::hasTable('employees'));
        $this->assertTrue(Schema::hasTable('ref_pegawai'));
        $this->assertTrue(Schema::hasTable('master_person_index'));
        $this->assertTrue(Schema::hasTable('ref_poliklinik'));
        $this->assertTrue(Schema::hasTable('ref_dokter'));
        $this->assertTrue(Schema::hasTable('trx_jadwal_dokter'));
        $this->assertSame($empId, (int) DB::table('ref_pegawai')->where('id', $empId)->value('id'));
        $this->assertSame('signatures/employees/emp-57.png', DB::table('ref_pegawai')->where('id', $empId)->value('ttd'));
        $this->assertSame('signatures/doctors/doc-57.png', DB::table('ref_dokter')->where('id', $docId)->value('ttd'));
        $this->assertSame('Pegawai Pra-000005', DB::table('master_person_index')
            ->where('id', DB::table('ref_pegawai')->where('id', $empId)->value('id_mpi'))
            ->value('nama'));

        $seededAdmin = DB::table('users')->where('username', 'admin')->first();
        $ambiguousAdmin = DB::table('users')->where('username', 'extra.admin.57')->first();

        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $seededAdmin->permission_source);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $ambiguousAdmin->permission_source);
    }
}
