<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Employee;
use App\Models\MasterData\Doctor;
use App\Models\MasterData\DoctorSchedule;
use App\Models\Polyclinic;
use App\Support\DeletedMarker;
use App\Support\LegacyAccess;
use App\Support\SdmAndPolyclinicMigrationSafeguard;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class SdmAndPolyclinicSchemaUpgradeMigrationTest extends TestCase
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

    public function test_upgrade_migrates_populated_sdm_and_polyclinic_data_preserves_ids_and_supports_rollback(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $preUpgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name < '2026_12_03_000013',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($preUpgradeFiles);

        $this->assertTrue(Schema::hasTable('polyclinics'));
        $this->assertTrue(Schema::hasTable('employees'));
        $this->assertTrue(Schema::hasTable('specializations'));
        $this->assertTrue(Schema::hasTable('doctors'));
        $this->assertTrue(Schema::hasTable('doctor_schedules'));
        $this->assertFalse(Schema::hasTable('ref_poliklinik'));

        $now = '2026-12-01 09:00:00';
        DB::table('ref_pendidikan')->insert([
            'id' => 11,
            'pendidikan' => 'S1 Profesi',
            'status' => '1',
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            'id_user' => 0,
        ]);
        DB::table('ref_pekerjaan')->insert([
            'id' => 12,
            'pekerjaan' => 'Dokter Spesialis',
            'status' => '1',
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            'id_user' => 0,
        ]);
        DB::table('ref_jabatan')->insert([
            'id' => 13,
            'jabatan' => 'Dokter',
            'status' => '1',
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            'id_user' => 0,
        ]);

        DB::table('polyclinics')->insert([
            [
                'id' => 101,
                'code' => 'POLI-INT',
                'parent_id' => null,
                'name' => 'Poli Penyakit Dalam',
                'service_type' => 'rawat-jalan',
                'is_visible' => true,
                'is_online_visible' => true,
                'quota' => 30,
                'jkn_quota' => 20,
                'bpjs_code' => 'INT',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 102,
                'code' => 'POLI-SUB',
                'parent_id' => 101,
                'name' => 'Sub Poli Gastro',
                'service_type' => 'rawat-jalan',
                'is_visible' => true,
                'is_online_visible' => false,
                'quota' => 10,
                'jkn_quota' => 5,
                'bpjs_code' => null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
        ]);

        DB::table('specializations')->insert([
            'id' => 201,
            'code' => 'SP-PD',
            'name' => 'Spesialis Penyakit Dalam',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        DB::table('employees')->insert([
            'id' => 500,
            'code' => 'NIP-500',
            'national_id' => '3404010101800001',
            'name' => 'dr. Upgrade Test, Sp.PD',
            'gender' => 'L',
            'blood_type' => 'Unknown',
            'allergies' => 'Sulfonamida',
            'phone' => '08129990000',
            'signature_path' => 'signatures/employees/emp-500.png',
            'education_id' => 11,
            'occupation_id' => 12,
            'position_id' => 13,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        DB::table('doctors')->insert([
            'id' => 301,
            'employee_id' => 500,
            'specialization_id' => 201,
            'str_number' => 'STR-301',
            'sip_number' => 'SIP-301',
            'sip_valid_until' => '2030-12-31',
            'bpjs_dpjp_code' => 'DPJP-301',
            'ihs_number' => 'IHS-DOC-301',
            'signature_path' => 'signatures/doctors/doc-301.png',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        DB::table('doctor_schedules')->insert([
            'id' => 401,
            'doctor_id' => 301,
            'polyclinic_id' => 101,
            'day_of_week' => 3,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'is_holiday' => false,
            'online_quota' => 15,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        // Jalankan migrasi 000013 dan pastikan ID serta relasi tetap utuh.
        $remainingFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name >= '2026_12_03_000013',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($remainingFiles);

        $this->assertFalse(Schema::hasTable('polyclinics'));
        $this->assertFalse(Schema::hasTable('employees'));
        $this->assertFalse(Schema::hasTable('specializations'));
        $this->assertFalse(Schema::hasTable('doctors'));
        $this->assertFalse(Schema::hasTable('doctor_schedules'));

        $this->assertTrue(Schema::hasTable('ref_poliklinik'));
        $this->assertTrue(Schema::hasTable('master_person_index'));
        $this->assertTrue(Schema::hasTable('ref_pegawai'));
        $this->assertTrue(Schema::hasTable('ref_spesialisasi'));
        $this->assertTrue(Schema::hasTable('ref_dokter'));
        $this->assertTrue(Schema::hasTable('trx_jadwal_dokter'));

        $employee = Employee::with(['person', 'education', 'occupation', 'position'])->findOrFail(500);
        $this->assertSame('NIP-500', $employee->code);
        $this->assertSame('dr. Upgrade Test, Sp.PD', $employee->name);
        $this->assertSame('Unknown', $employee->blood_type);
        $this->assertSame('Sulfonamida', $employee->allergies);
        $this->assertSame('S1 Profesi', $employee->education?->name);
        $this->assertSame('Dokter Spesialis', $employee->occupation?->name);
        $this->assertSame('Dokter', $employee->position?->name);
        $this->assertSame('signatures/employees/emp-500.png', $employee->signature_path);
        $this->assertSame('signatures/employees/emp-500.png', DB::table('ref_pegawai')->where('id', 500)->value('ttd'));

        $doctor = Doctor::with(['person', 'employee', 'specialization'])->findOrFail(301);
        $this->assertSame('STR-301', $doctor->str_number);
        $this->assertSame(500, $doctor->employee?->id);
        $this->assertSame('Spesialis Penyakit Dalam', $doctor->specialization?->name);
        $this->assertSame('signatures/doctors/doc-301.png', DB::table('ref_dokter')->where('id', 301)->value('ttd'));
        $this->assertSame('signatures/doctors/doc-301.png', $doctor->signature);
        $this->assertSame('signatures/doctors/doc-301.png', $doctor->signature_path);
        $this->assertSame('IHS-DOC-301', $doctor->ihs_number);
        $this->assertSame('2030-12-31', $doctor->sip_valid_until);
        $this->assertStringContainsString('signatures/doctors/doc-301.png', (string) $doctor->resolvedSignatureUrl());

        $subPoly = Polyclinic::with('parent')->findOrFail(102);
        $this->assertSame(101, $subPoly->resolvedParentId());
        $this->assertSame('Poli Penyakit Dalam', $subPoly->parent?->name);

        $schedule = DoctorSchedule::with(['doctor.person', 'polyclinic'])->findOrFail(401);
        $this->assertSame(3, $schedule->day_of_week);
        $this->assertSame('Rabu', $schedule->hari_praktik);
        $this->assertSame(ActiveFlag::Active, $schedule->status);

        // Uji rollback `down()` memulihkan kembali tabel sumber beserta data tanpa kehilangan baris.
        $migrator->rollback([database_path('migrations')], ['step' => 1]);

        $this->assertTrue(Schema::hasTable('polyclinics'));
        $this->assertTrue(Schema::hasTable('employees'));
        $this->assertTrue(Schema::hasTable('doctors'));
        $this->assertTrue(Schema::hasTable('doctor_schedules'));
        $this->assertFalse(Schema::hasTable('ref_poliklinik'));
        $this->assertTrue(Schema::hasColumn('doctors', 'signature_path'));
        $this->assertFalse(Schema::hasColumn('doctors', 'signature'));
        $this->assertSame('dr. Upgrade Test, Sp.PD', DB::table('employees')->where('id', 500)->value('name'));
        $this->assertSame('signatures/employees/emp-500.png', DB::table('employees')->where('id', 500)->value('signature_path'));
        $this->assertSame(301, (int) DB::table('doctors')->where('id', 301)->value('id'));
        $this->assertSame('signatures/doctors/doc-301.png', DB::table('doctors')->where('id', 301)->value('signature_path'));
        $this->assertSame('IHS-DOC-301', DB::table('doctors')->where('id', 301)->value('ihs_number'));
        $this->assertSame('2030-12-31', DB::table('doctors')->where('id', 301)->value('sip_valid_until'));
        $this->assertSame(401, (int) DB::table('doctor_schedules')->where('id', 401)->value('id'));
    }

    public function test_safeguard_aborts_000013_when_id_collision_exists_without_dropping_source_tables(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $preUpgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name < '2026_12_03_000013',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($preUpgradeFiles);

        DB::table('polyclinics')->insert([
            'id' => 777,
            'code' => 'POLI-777',
            'name' => 'Poli Bentrok',
            'service_type' => 'rawat-jalan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Simulasikan tabel SIMRS target parsial sudah berisi ID yang bentrok.
        Schema::create('ref_poliklinik', function ($table): void {
            $table->id();
            $table->string('kode', 50)->nullable();
            $table->string('nama', 100);
        });
        DB::table('ref_poliklinik')->insert([
            'id' => 777,
            'kode' => 'SIMRS-777',
            'nama' => 'Poli Target Bentrok',
        ]);

        $remainingFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name >= '2026_12_03_000013',
            ARRAY_FILTER_USE_BOTH,
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('benturan ID antara polyclinics dan ref_poliklinik: [777]');

        try {
            $migrator->runPending($remainingFiles);
        } finally {
            $this->assertTrue(Schema::hasTable('polyclinics'));
            $this->assertSame('Poli Bentrok', DB::table('polyclinics')->where('id', 777)->value('name'));
        }
    }

    public function test_safeguard_aborts_if_doctor_signature_path_is_lost_before_dropping_sources(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $preUpgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name < '2026_12_03_000013',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($preUpgradeFiles);

        $now = '2026-12-01 09:00:00';
        $empId = DB::table('employees')->insertGetId([
            'code' => 'NIP-901',
            'name' => 'dr. Safeguard TTD',
            'signature_path' => 'signatures/employees/emp-901.png',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $docId = DB::table('doctors')->insertGetId([
            'employee_id' => $empId,
            'str_number' => 'STR-901',
            'signature_path' => 'signatures/doctors/doc-901.png',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Simulasikan tabel SIMRS target parsial di mana ttd dokter gagal tersalin (null).
        Schema::create('master_person_index', function ($table): void {
            $table->id();
            $table->string('nama', 150)->nullable();
        });
        $mpiId = DB::table('master_person_index')->insertGetId(['nama' => 'dr. Safeguard TTD']);

        Schema::create('ref_pegawai', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('id_mpi')->nullable();
            $table->text('ttd')->nullable();
        });
        DB::table('ref_pegawai')->insert([
            'id' => $empId,
            'id_mpi' => $mpiId,
            'ttd' => 'signatures/employees/emp-901.png',
        ]);

        Schema::create('ref_dokter', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('id_mpi')->nullable();
            $table->text('ttd')->nullable();
        });
        DB::table('ref_dokter')->insert([
            'id' => $docId,
            'id_mpi' => $mpiId,
            'ttd' => null,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("doctors.signature_path tidak tersalin utuh ke ref_dokter.ttd pada ID: [{$docId}]");

        (new SdmAndPolyclinicMigrationSafeguard)->assertPostCopyIntegrity();
    }
}
