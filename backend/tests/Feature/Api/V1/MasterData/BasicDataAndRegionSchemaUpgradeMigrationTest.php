<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Models\ActivityType;
use App\Models\DietType;
use App\Models\Education;
use App\Models\Employee;
use App\Models\Guarantor;
use App\Models\LetterType;
use App\Models\MasterData\FollowUpHandling;
use App\Models\MasterData\Position;
use App\Models\MasterData\RadiologyGroup;
use App\Models\Occupation;
use App\Models\ServiceType;
use App\Models\Village;
use App\Support\BasicDataAndRegionSchemaLengthAudit;
use App\Support\DeletedMarker;
use App\Support\LegacyAccess;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BasicDataAndRegionSchemaUpgradeMigrationTest extends TestCase
{
    private string $tempReportDir;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('simrs.legacy_enabled', false);
        LegacyAccess::clearCache();
        $this->tempReportDir = storage_path('framework/testing/basic-data-length-reports');
    }

    protected function tearDown(): void
    {
        if (File::isDirectory($this->tempReportDir)) {
            File::deleteDirectory($this->tempReportDir);
        }

        LegacyAccess::clearCache();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_upgrade_populated_database_audits_overflow_rows_migrates_all_tables_and_preserves_relations(): void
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

        foreach ([
            'educations', 'occupations', 'positions', 'service_types', 'diet_types',
            'activity_types', 'letter_types', 'follow_up_handlings', 'guarantors',
            'provinces', 'regencies', 'districts', 'villages',
        ] as $legacyAppTable) {
            $this->assertTrue(Schema::hasTable($legacyAppTable), "Tabel pra-migrasi {$legacyAppTable} harus ada.");
        }

        $now = '2026-12-01 09:00:00';
        $longEdu1 = 'Pendidikan Khusus '.str_repeat('A', 40).' Pertama';
        $longEdu2 = 'Pendidikan Khusus '.str_repeat('A', 40).' Kedua';
        $longGuarantorName = 'Asuransi Kesehatan Perusahaan Terpadu '.str_repeat('Z', 30); // > 50 chars

        DB::table('educations')->insert([
            ['id' => 10, 'legacy_id' => '10', 'name' => 'S1', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
            ['id' => 11, 'legacy_id' => '11', 'name' => $longEdu1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
            ['id' => 12, 'legacy_id' => '12', 'name' => $longEdu2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
        ]);
        DB::table('occupations')->insert([
            ['id' => 20, 'legacy_id' => '20', 'name' => 'Dokter', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
        ]);
        DB::table('positions')->insert([
            ['id' => 30, 'legacy_id' => 30, 'name' => 'Kepala Unit', 'description' => 'Koordinator layanan', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
        ]);
        DB::table('service_types')->insert([
            ['id' => 40, 'legacy_id' => 40, 'name' => 'Rawat Jalan', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
        ]);
        DB::table('diet_types')->insert([
            ['id' => 50, 'legacy_id' => 50, 'name' => 'Diet Rendah Garam', 'description' => 'Untuk hipertensi', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
        ]);
        DB::table('activity_types')->insert([
            ['id' => 60, 'legacy_id' => 60, 'parent_id' => null, 'name' => 'Radiologi', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
            ['id' => 61, 'legacy_id' => 61, 'parent_id' => 60, 'name' => 'Foto Thorax', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
        ]);
        DB::table('letter_types')->insert([
            ['id' => 70, 'legacy_id' => 70, 'name' => 'Surat Sehat', 'description' => 'Keterangan sehat', 'legacy_resource' => 'surat_sehat.php', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
        ]);
        DB::table('follow_up_handlings')->insert([
            ['id' => 80, 'legacy_id' => 80, 'code' => 'SMB', 'name' => 'Sembuh', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
        ]);
        DB::table('guarantors')->insert([
            [
                'id' => 90,
                'legacy_id' => 90,
                'code' => 'ASR-90',
                'name' => $longGuarantorName,
                'is_government' => false,
                'inacbg_id' => '99',
                'type' => 'private_insurance',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
        ]);

        DB::table('provinces')->insert([
            ['id' => 34, 'legacy_id' => '34', 'name' => 'DI YOGYAKARTA', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('regencies')->insert([
            ['id' => 3471, 'legacy_id' => '3471', 'code' => '3471', 'name' => 'KOTA YOGYAKARTA', 'province_id' => 34, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
        ]);
        DB::table('districts')->insert([
            ['id' => 347101, 'legacy_id' => '347101', 'code' => '3471010', 'name' => 'MANTRIJERON', 'regency_id' => 3471, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
        ]);
        DB::table('villages')->insert([
            ['id' => 100, 'legacy_id' => '100', 'code' => '3471010001', 'name' => 'GEDONGKIWO', 'district_id' => 347101, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
            ['id' => 101, 'legacy_id' => '101', 'code' => '3471010002', 'name' => 'SURYODININGRATAN', 'district_id' => 347101, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => '2026-12-01 10:00:00'],
        ]);

        DB::table('employees')->insert([
            'id' => 500,
            'name' => 'Pegawai Migrasi',
            'education_id' => 10,
            'occupation_id' => 20,
            'position_id' => 30,
            'province_id' => '34',
            'regency_id' => '3471',
            'district_id' => '347101',
            'village_id' => '100',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('radiology_categories')->insert([
            'id' => 1, 'name' => 'USG', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('radiology_types')->insert([
            'id' => 1, 'name' => 'Non Kontras', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('radiology_groups')->insert([
            'id' => 700,
            'name' => 'USG Abdomen',
            'radiology_category_id' => 1,
            'radiology_type_id' => 1,
            'activity_type_id' => 61,
            'price' => 150000,
            'interpretation_price' => 50000,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $reportPath = $this->tempReportDir.'/audit-pre-migration.md';
        $exitCode = Artisan::call('simrs:audit-basic-data-lengths', [
            '--scope' => 'pre_migration',
            '--output' => $reportPath,
            '--fail-on-overflow' => true,
        ]);
        $this->assertSame(1, $exitCode);
        $this->assertFileExists($reportPath);

        $audit = (new BasicDataAndRegionSchemaLengthAudit)->auditPreMigration();
        $this->assertSame(3, $audit['overflow_count']);
        $this->assertCount(1, $audit['collision_risks']);
        $this->assertSame('educations', $audit['collision_risks'][0]['source_table']);

        $upgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name >= '2026_12_02_000005',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($upgradeFiles);

        foreach ([
            'educations', 'occupations', 'positions', 'service_types', 'diet_types',
            'activity_types', 'letter_types', 'follow_up_handlings', 'guarantors',
            'provinces', 'regencies', 'districts', 'villages',
        ] as $legacyAppTable) {
            $this->assertFalse(Schema::hasTable($legacyAppTable), "Tabel lama {$legacyAppTable} seharusnya sudah dihapus.");
        }

        foreach ([
            'ref_pendidikan', 'ref_pekerjaan', 'ref_jabatan', 'ref_jenis_layanan', 'ref_jenis_diet',
            'ref_jenis_kegiatan', 'ref_jenis_surat', 'ref_penanganan_lanjutan', 'ref_jenis_asuransi',
            'ref_provinsi', 'ref_kabupaten', 'ref_kecamatan', 'ref_kelurahan',
        ] as $simrsTable) {
            $this->assertTrue(Schema::hasTable($simrsTable), "Tabel SIMRS {$simrsTable} harus terbentuk.");
        }

        $this->assertSame('S1', Education::findOrFail(10)->name);
        $this->assertSame('Dokter', Occupation::findOrFail(20)->name);
        $this->assertSame('Kepala Unit', Position::findOrFail(30)->name);
        $this->assertSame('Rawat Jalan', ServiceType::findOrFail(40)->name);
        $this->assertSame('Diet Rendah Garam', DietType::findOrFail(50)->name);
        $this->assertSame('Surat Sehat', LetterType::findOrFail(70)->name);
        $this->assertSame('Sembuh', FollowUpHandling::findOrFail(80)->name);

        $guarantor = Guarantor::findOrFail(90);
        $this->assertLessThanOrEqual(50, mb_strlen($guarantor->name));

        $childActivity = ActivityType::with('parent')->findOrFail(61);
        $this->assertSame(60, $childActivity->parent?->id);
        $this->assertSame('Radiologi', $childActivity->parent?->name);

        $radGroup = RadiologyGroup::with('activityType')->findOrFail(700);
        $this->assertSame('Foto Thorax', $radGroup->activityType?->name);

        $employee = Employee::with(['education', 'occupation', 'position'])->findOrFail(500);
        $this->assertSame('S1', $employee->education?->name);
        $this->assertSame('Dokter', $employee->occupation?->name);
        $this->assertSame('Kepala Unit', $employee->position?->name);

        $village = Village::with('district.regency.province')->findOrFail(100);
        $this->assertSame('GEDONGKIWO', $village->name);
        $this->assertSame('MANTRIJERON', $village->district?->name);
        $this->assertSame('KOTA YOGYAKARTA', $village->district?->regency?->name);
        $this->assertSame('DI YOGYAKARTA', $village->district?->regency?->province?->name);

        $this->assertNull(Village::find(101));
        $this->assertDatabaseHas('ref_kelurahan', ['id' => 101]);
        $this->assertDatabaseMissing('ref_kelurahan', [
            'id' => 101,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);

        $postAudit = (new BasicDataAndRegionSchemaLengthAudit)->auditSimrsTables();
        $this->assertSame(0, $postAudit['overflow_count']);
    }
}
