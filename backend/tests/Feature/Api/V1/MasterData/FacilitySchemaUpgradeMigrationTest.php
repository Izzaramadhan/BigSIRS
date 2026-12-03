<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Bed;
use App\Models\MasterData\Building;
use App\Models\MasterData\Floor;
use App\Models\MasterData\Room;
use App\Models\MasterData\RoomClass;
use App\Models\MasterData\Ward;
use App\Models\User;
use App\Support\DeletedMarker;
use App\Support\FacilitySchemaLengthAudit;
use App\Support\LegacyAccess;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class FacilitySchemaUpgradeMigrationTest extends TestCase
{
    private string $tempReportDir;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('simrs.legacy_enabled', false);
        LegacyAccess::clearCache();
        $this->tempReportDir = storage_path('framework/testing/facility-length-reports');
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

    public function test_upgrade_populated_database_reports_overflow_rows_migrates_data_and_preserves_bed_relations(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $preUpgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name < '2026_12_02_000003',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($preUpgradeFiles);

        $this->assertTrue(Schema::hasTable('buildings'));
        $this->assertTrue(Schema::hasTable('floors'));
        $this->assertTrue(Schema::hasTable('wards'));
        $this->assertTrue(Schema::hasTable('room_classes'));
        $this->assertTrue(Schema::hasTable('rooms'));
        $this->assertTrue(Schema::hasTable('beds'));
        $this->assertFalse(Schema::hasTable('ref_kamar'));
        $this->assertFalse(Schema::hasTable('ref_bed'));

        $now = '2026-12-01 08:00:00';
        $longBuildingName = 'Gedung '.str_repeat('X', 109); // 115 chars > 100
        $longFloorName = 'Lantai '.str_repeat('Y', 103); // 110 chars > 100
        $longWardName = 'Bangsal '.str_repeat('Z', 102); // 110 chars > 100
        $longClassCode = 'KLS-OVER-CODE-12'; // 16 chars > 10
        $longClassName = 'Kelas '.str_repeat('A', 54); // 60 chars > 50
        $longClassDesc = 'Deskripsi '.str_repeat('D', 50); // 60 chars > 50
        $longAplicareCode = 'APL1234'; // 7 chars > 5
        $longSirsCode = 'SIRS-'.str_repeat('S', 105); // 110 chars > 100
        $longRoomCode1 = 'KMR-2026-001-A'; // 14 chars > 10, truncates to KMR-2026-0
        $longRoomCode2 = 'KMR-2026-002-B'; // 14 chars > 10, truncates to KMR-2026-0 (collision)
        $longRoomName = 'Kamar '.str_repeat('R', 104); // 110 chars > 100
        $longBedName = 'Bed '.str_repeat('B', 108); // 112 chars > 100

        DB::table('buildings')->insert([
            [
                'id' => 10,
                'legacy_id' => null,
                'name' => 'Gedung Rawat Inap Terpadu',
                'description' => 'Gedung utama',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 11,
                'legacy_id' => null,
                'name' => $longBuildingName,
                'description' => 'Nama melebihi batas',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 12,
                'legacy_id' => null,
                'name' => 'Gedung Arsip Lama',
                'description' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => '2026-11-01 10:00:00',
            ],
        ]);

        DB::table('floors')->insert([
            [
                'id' => 10,
                'building_id' => 10,
                'name' => 'Lantai 2',
                'description' => 'Sayap Timur',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 11,
                'building_id' => 11,
                'name' => $longFloorName,
                'description' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 12,
                'building_id' => 10,
                'name' => 'Lantai Terhapus',
                'description' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => '2026-11-02 10:00:00',
            ],
        ]);

        DB::table('wards')->insert([
            [
                'id' => 10,
                'floor_id' => 10,
                'name' => 'Bangsal Anggrek',
                'description' => 'Rawat inap dewasa',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 11,
                'floor_id' => 11,
                'name' => $longWardName,
                'description' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 12,
                'floor_id' => 10,
                'name' => 'Bangsal Terhapus',
                'description' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => '2026-11-03 10:00:00',
            ],
        ]);

        DB::table('room_classes')->insert([
            [
                'id' => 20,
                'legacy_id' => null,
                'code' => 'KLS-VIP1',
                'name' => 'Kelas VIP A',
                'price' => 350000.00,
                'description' => 'VIP dengan Sofa Bed',
                'aplicare_code' => 'VIP1',
                'sirs_code' => 'SIRS-01',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 21,
                'legacy_id' => null,
                'code' => $longClassCode,
                'name' => $longClassName,
                'price' => 500000.00,
                'description' => $longClassDesc,
                'aplicare_code' => $longAplicareCode,
                'sirs_code' => $longSirsCode,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 22,
                'legacy_id' => null,
                'code' => 'KLS-DEL',
                'name' => 'Kelas Nonaktif',
                'price' => 100000.00,
                'description' => null,
                'aplicare_code' => null,
                'sirs_code' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => '2026-11-04 10:00:00',
            ],
        ]);

        DB::table('rooms')->insert([
            [
                'id' => 30,
                'ward_id' => 10,
                'room_class_id' => 20,
                'class_id' => 20,
                'legacy_id' => null,
                'code' => 'KMR-301',
                'name' => 'Kamar Anggrek 301',
                'description' => 'Kamar standar upgrade',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 31,
                'ward_id' => 10,
                'room_class_id' => null,
                'class_id' => 20,
                'legacy_id' => null,
                'code' => $longRoomCode1,
                'name' => $longRoomName,
                'description' => 'Memakai fallback class_id lama',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 32,
                'ward_id' => 11,
                'room_class_id' => 21,
                'class_id' => null,
                'legacy_id' => null,
                'code' => $longRoomCode2,
                'name' => 'Kamar Tabrakan Kode',
                'description' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 33,
                'ward_id' => 10,
                'room_class_id' => 20,
                'class_id' => 20,
                'legacy_id' => null,
                'code' => 'KMR-DEL',
                'name' => 'Kamar Terhapus',
                'description' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => '2026-11-05 10:00:00',
            ],
        ]);

        DB::table('beds')->insert([
            [
                'id' => 40,
                'room_id' => 30,
                'name' => 'Bed 301-A',
                'description' => 'Dekat jendela timur',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 41,
                'room_id' => 31,
                'name' => 'Bed Legacy Class',
                'description' => 'Menunjuk kamar dengan class_id lama',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 42,
                'room_id' => 30,
                'name' => $longBedName,
                'description' => 'Bed dengan nama melebihi batas',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 43,
                'room_id' => 30,
                'name' => 'Bed Terhapus',
                'description' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => '2026-11-06 10:00:00',
            ],
            [
                'id' => 44,
                'room_id' => 32,
                'name' => 'Bed Tunggal 32',
                'description' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
        ]);

        // 1. Sebelum migrasi, hasilkan laporan baris yang melebihi batas panjang + risiko tabrakan kode.
        $markdownPath = $this->tempReportDir.'/pre-migration-lengths.md';
        $jsonPath = $this->tempReportDir.'/pre-migration-lengths.json';

        $this->artisan('simrs:audit-facility-lengths', [
            '--fail-on-overflow' => true,
            '--output' => $markdownPath,
        ])->assertExitCode(1);

        $this->artisan('simrs:audit-facility-lengths', [
            '--output' => $jsonPath,
        ])->assertExitCode(0);

        $this->assertFileExists($markdownPath);
        $this->assertFileExists($jsonPath);

        /** @var array<string, mixed> $jsonReport */
        $jsonReport = json_decode(File::get($jsonPath), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('pre_migration', $jsonReport['scope']);
        $this->assertSame(12, $jsonReport['overflow_count']);
        $this->assertCount(1, $jsonReport['collision_risks']);
        $this->assertSame('kmr-2026-0', $jsonReport['collision_risks'][0]['truncated_key']);
        $this->assertSame([31, 32], $jsonReport['collision_risks'][0]['row_ids']);

        $markdownContent = File::get($markdownPath);
        $this->assertStringContainsString('`ref_gedung.nama`', $markdownContent);
        $this->assertStringContainsString('`ref_kelas.kode_aplicares`', $markdownContent);
        $this->assertStringContainsString('`ref_kamar.kode`', $markdownContent);
        $this->assertStringContainsString('`ref_bed.nama`', $markdownContent);
        $this->assertStringContainsString('Risiko Tabrakan Kode Setelah Pemotongan', $markdownContent);

        // 2. Jalankan migrasi upgrade (`000003` & `000004`): tabrakan kode Kamar harus menghentikan upgrade sebelum perubahan skema.
        $upgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name >= '2026_12_02_000003',
            ARRAY_FILTER_USE_BOTH,
        );

        try {
            $migrator->runPending($upgradeFiles);
            $this->fail('Upgrade seharusnya berhenti karena tabrakan kode Kamar setelah pemotongan.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('rooms.code', $exception->getMessage());
            $this->assertStringContainsString('kmr-2026-0', $exception->getMessage());
            $this->assertStringContainsString('[31, 32]', $exception->getMessage());
        }

        // Pastikan skema pra-upgrade masih utuh (tidak ada DDL yang dieksekusi: tabel lama ada, ref_* belum ada, FK bed -> rooms tetap utuh).
        $this->assertLegacyFacilitySchemaIntact();
        $this->assertDatabaseMissing('migrations', ['migration' => '2026_12_02_000003_refactor_rooms_to_ref_kamar_table']);
        $this->assertDatabaseMissing('migrations', ['migration' => '2026_12_02_000004_refactor_facility_and_bed_tables_to_simrs_schema']);
        $this->assertSame(4, DB::table('rooms')->count());
        $this->assertSame($longRoomCode1, DB::table('rooms')->where('id', 31)->value('code'));
        $this->assertSame($longRoomCode2, DB::table('rooms')->where('id', 32)->value('code'));

        // 3. Selesaikan tabrakan kode Kamar, pastikan audit bebas tabrakan, lalu jalankan ulang upgrade hingga tuntas.
        DB::table('rooms')->where('id', 32)->update(['code' => 'KMR-2026-B']);

        $this->artisan('simrs:audit-facility-lengths', [
            '--output' => $jsonPath,
        ])->assertExitCode(0);

        /** @var array<string, mixed> $resolvedReport */
        $resolvedReport = json_decode(File::get($jsonPath), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(11, $resolvedReport['overflow_count']);
        $this->assertSame([], $resolvedReport['collision_risks']);

        $migrator->runPending($upgradeFiles);

        foreach (['buildings', 'floors', 'wards', 'room_classes', 'rooms', 'beds'] as $oldTable) {
            $this->assertFalse(Schema::hasTable($oldTable));
        }

        foreach (['ref_gedung', 'ref_lantai', 'ref_bangsal', 'ref_kelas', 'ref_kamar', 'ref_bed'] as $newTable) {
            $this->assertTrue(Schema::hasTable($newTable));
        }

        // 4. Verifikasi hasil pemindahan data (ID, status, deleted_at, pemotongan panjang, nol kode duplikat, dan audit pasca migrasi).
        $this->assertSame(3, DB::table('ref_gedung')->count());
        $this->assertSame(3, DB::table('ref_lantai')->count());
        $this->assertSame(3, DB::table('ref_bangsal')->count());
        $this->assertSame(3, DB::table('ref_kelas')->count());
        $this->assertSame(4, DB::table('ref_kamar')->count());
        $this->assertSame(5, DB::table('ref_bed')->count());

        $activeRoomCodes = DB::table('ref_kamar')
            ->where('status', ActiveFlag::Active->value)
            ->pluck('kode')
            ->map(static fn (mixed $code): string => strtolower(trim((string) $code)))
            ->all();
        $this->assertCount(count(array_unique($activeRoomCodes)), $activeRoomCodes);

        $this->assertDatabaseHas('ref_gedung', [
            'id' => 11,
            'nama' => mb_substr($longBuildingName, 0, 100),
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);
        $this->assertDatabaseHas('ref_gedung', [
            'id' => 12,
            'nama' => 'Gedung Arsip Lama',
            'status' => ActiveFlag::Inactive->value,
            'deleted_at' => '2026-11-01 10:00:00',
        ]);
        $this->assertDatabaseHas('ref_kelas', [
            'id' => 21,
            'kode' => mb_substr($longClassCode, 0, 10),
            'nama' => mb_substr($longClassName, 0, 50),
            'deskripsi' => mb_substr($longClassDesc, 0, 50),
            'kode_aplicares' => mb_substr($longAplicareCode, 0, 5),
            'kode_sirs' => mb_substr($longSirsCode, 0, 100),
            'harga' => 500000,
        ]);
        $this->assertDatabaseHas('ref_kamar', [
            'id' => 31,
            'id_bangsal' => 10,
            'id_kelas' => 20,
            'kode' => 'KMR-2026-0',
            'nama' => mb_substr($longRoomName, 0, 100),
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);
        $this->assertDatabaseHas('ref_kamar', [
            'id' => 32,
            'kode' => 'KMR-2026-B',
            'status' => ActiveFlag::Active->value,
        ]);
        $this->assertDatabaseHas('ref_kamar', [
            'id' => 33,
            'status' => ActiveFlag::Inactive->value,
            'deleted_at' => '2026-11-05 10:00:00',
        ]);
        $this->assertDatabaseHas('ref_bed', [
            'id' => 42,
            'id_kamar' => 30,
            'nama' => mb_substr($longBedName, 0, 100),
            'tersedia' => 'kosong',
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);
        $this->assertDatabaseHas('ref_bed', [
            'id' => 43,
            'id_kamar' => 30,
            'status' => ActiveFlag::Inactive->value,
            'deleted_at' => '2026-11-06 10:00:00',
        ]);

        // Pastikan setelah migrasi tidak ada lagi baris ref_* yang melebihi batas panjang SIMRS.
        $postAudit = app(FacilitySchemaLengthAudit::class)->auditSimrsTables();
        $this->assertSame(0, $postAudit['overflow_count']);

        // 5. Verifikasi relasi Eloquent & API Bed setelah pemindahan data.
        $this->assertCount(2, Building::query()->get());
        $this->assertCount(2, Floor::query()->get());
        $this->assertCount(2, Ward::query()->get());
        $this->assertCount(2, RoomClass::query()->get());
        $this->assertCount(3, Room::query()->get());
        $this->assertCount(4, Bed::query()->get());

        $migratedRoom30 = Room::with(['ward.floor.building', 'roomClass', 'beds'])->findOrFail(30);
        $this->assertSame([40, 42], $migratedRoom30->beds->pluck('id')->sort()->values()->all());

        $migratedBed40 = Bed::with(['room.ward.floor.building', 'room.roomClass'])->findOrFail(40);
        $this->assertSame(30, $migratedBed40->room?->id);
        $this->assertSame(10, $migratedBed40->room?->ward?->id);
        $this->assertSame(10, $migratedBed40->room?->ward?->floor?->id);
        $this->assertSame(10, $migratedBed40->room?->ward?->floor?->building?->id);
        $this->assertSame(20, $migratedBed40->room?->roomClass?->id);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->getJson('/api/v1/master-data/beds?per_page=-1')
            ->assertOk()
            ->assertJsonCount(4, 'data');

        $this->actingAs($admin)
            ->getJson('/api/v1/master-data/beds/41')
            ->assertOk()
            ->assertJsonPath('data.room.id', 31)
            ->assertJsonPath('data.room.room_class.id', 20)
            ->assertJsonPath('data.room.ward.id', 10)
            ->assertJsonPath('data.room.ward.floor.building.name', 'Gedung Rawat Inap Terpadu');

        $this->actingAs($admin)
            ->postJson('/api/v1/master-data/beds', [
                'room_id' => 30,
                'name' => 'Bed Baru Pasca Upgrade',
                'description' => 'Bed baru pada kamar hasil migrasi',
            ])
            ->assertCreated()
            ->assertJsonPath('data.room_id', 30)
            ->assertJsonPath('data.room.ward.id', 10);

        $this->actingAs($admin)
            ->deleteJson('/api/v1/master-data/rooms/30')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Kamar tidak dapat dihapus karena masih digunakan oleh data tempat tidur (bed).');

        $this->actingAs($admin)
            ->deleteJson('/api/v1/master-data/beds/44')
            ->assertNoContent();

        $this->actingAs($admin)
            ->deleteJson('/api/v1/master-data/rooms/32')
            ->assertNoContent();
    }

    public function test_upgrade_halts_before_schema_changes_on_case_insensitive_short_and_long_room_code_collision(): void
    {
        $upgradeFiles = $this->preparePreUpgradeFacilitySchema();
        $now = '2026-12-01 08:00:00';

        DB::table('buildings')->insert(['id' => 1, 'name' => 'Gedung A', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('floors')->insert(['id' => 1, 'building_id' => 1, 'name' => 'Lantai 1', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('wards')->insert(['id' => 1, 'floor_id' => 1, 'name' => 'Bangsal A', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('room_classes')->insert(['id' => 1, 'code' => 'VIP', 'name' => 'VIP', 'price' => 100000, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('rooms')->insert([
            [
                'id' => 1,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'KMR-2026-0',
                'name' => 'Kamar Pendek',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 2,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'kmr-2026-009-Z',
                'name' => 'Kamar Panjang Case Beda',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
        ]);
        DB::table('beds')->insert([
            'id' => 1,
            'room_id' => 2,
            'name' => 'Bed 1',
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        try {
            app('migrator')->runPending($upgradeFiles);
            $this->fail('Upgrade seharusnya dihentikan untuk tabrakan kode case-insensitive.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('rooms.code', $exception->getMessage());
            $this->assertStringContainsString('[1, 2]', $exception->getMessage());
        }

        $this->assertLegacyFacilitySchemaIntact();
        $this->assertSame(2, DB::table('rooms')->count());
        $this->assertSame(1, DB::table('beds')->count());
    }

    public function test_upgrade_halts_before_schema_changes_on_room_class_code_truncation_collision(): void
    {
        $upgradeFiles = $this->preparePreUpgradeFacilitySchema();
        $now = '2026-12-01 08:00:00';

        DB::table('buildings')->insert(['id' => 1, 'name' => 'Gedung A', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('floors')->insert(['id' => 1, 'building_id' => 1, 'name' => 'Lantai 1', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('wards')->insert(['id' => 1, 'floor_id' => 1, 'name' => 'Bangsal A', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('room_classes')->insert([
            ['id' => 10, 'code' => 'KLS-2026-001-A', 'name' => 'VIP 1', 'price' => 100000, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
            ['id' => 11, 'code' => 'KLS-2026-002-B', 'name' => 'VIP 2', 'price' => 200000, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null],
        ]);
        DB::table('rooms')->insert([
            'id' => 1,
            'ward_id' => 1,
            'room_class_id' => 10,
            'class_id' => 10,
            'code' => 'KMR-01',
            'name' => 'Kamar 01',
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        try {
            app('migrator')->runPending($upgradeFiles);
            $this->fail('Upgrade seharusnya dihentikan karena tabrakan kode kelas kamar.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('room_classes.code', $exception->getMessage());
            $this->assertStringContainsString('[10, 11]', $exception->getMessage());
        }

        $this->assertLegacyFacilitySchemaIntact();
    }

    public function test_soft_deleted_colliding_room_code_does_not_block_upgrade(): void
    {
        $upgradeFiles = $this->preparePreUpgradeFacilitySchema();
        $now = '2026-12-01 08:00:00';

        DB::table('buildings')->insert(['id' => 1, 'name' => 'Gedung A', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('floors')->insert(['id' => 1, 'building_id' => 1, 'name' => 'Lantai 1', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('wards')->insert(['id' => 1, 'floor_id' => 1, 'name' => 'Bangsal A', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('room_classes')->insert(['id' => 1, 'code' => 'VIP', 'name' => 'VIP', 'price' => 100000, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('rooms')->insert([
            [
                'id' => 1,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'KMR-2026-001-A',
                'name' => 'Kamar Aktif',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 2,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'KMR-2026-002-B',
                'name' => 'Kamar Arsip',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => '2026-11-01 10:00:00',
            ],
        ]);

        app('migrator')->runPending($upgradeFiles);

        $this->assertFalse(Schema::hasTable('rooms'));
        $this->assertTrue(Schema::hasTable('ref_kamar'));
        $this->assertSame(1, Room::query()->where('kode', 'KMR-2026-0')->count());
        $this->assertDatabaseHas('ref_kamar', [
            'id' => 2,
            'kode' => 'KMR-2026-0',
            'status' => ActiveFlag::Inactive->value,
            'deleted_at' => '2026-11-01 10:00:00',
        ]);
    }

    public function test_upgrade_halts_before_schema_changes_on_accent_only_and_truncated_accent_room_code_collisions(): void
    {
        $upgradeFiles = $this->preparePreUpgradeFacilitySchema();
        $now = '2026-12-01 08:00:00';

        DB::table('buildings')->insert(['id' => 1, 'name' => 'Gedung A', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('floors')->insert(['id' => 1, 'building_id' => 1, 'name' => 'Lantai 1', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('wards')->insert(['id' => 1, 'floor_id' => 1, 'name' => 'Bangsal A', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('room_classes')->insert(['id' => 1, 'code' => 'VIP', 'name' => 'VIP', 'price' => 100000, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('rooms')->insert([
            [
                'id' => 1,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'KMR-CAFE',
                'name' => 'Kamar Cafe Polos',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 2,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'KMR-CAFÉ',
                'name' => 'Kamar Cafe Aksen',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 3,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'KMR-2026-E01',
                'name' => 'Kamar Panjang E',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 4,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'KMR-2026-É02',
                'name' => 'Kamar Panjang Aksen E',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
        ]);
        DB::table('beds')->insert([
            'id' => 1,
            'room_id' => 1,
            'name' => 'Bed Cafe 1',
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        Config::set('database.connections.mysql.collation', 'utf8mb4_unicode_ci');

        $audit = app(FacilitySchemaLengthAudit::class)->auditPreMigration(null, ['rooms']);
        $this->assertCount(2, $audit['collision_risks']);
        $this->assertSame('kmr-cafe', $audit['collision_risks'][0]['truncated_key']);
        $this->assertSame([1, 2], $audit['collision_risks'][0]['row_ids']);
        $this->assertSame('kmr-2026-e', $audit['collision_risks'][1]['truncated_key']);
        $this->assertSame([3, 4], $audit['collision_risks'][1]['row_ids']);

        try {
            app('migrator')->runPending($upgradeFiles);
            $this->fail('Upgrade seharusnya berhenti karena tabrakan kode berbeda aksen di bawah collation utf8mb4_unicode_ci.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('rooms.code', $exception->getMessage());
            $this->assertStringContainsString('kmr-cafe', $exception->getMessage());
            $this->assertStringContainsString('kmr-2026-e', $exception->getMessage());
        }

        $this->assertLegacyFacilitySchemaIntact();

        // Jika collation tujuan bersifat accent-sensitive (`utf8mb4_0900_as_cs`), kode berbeda aksen tidak bertabrakan.
        Config::set('database.connections.mysql.collation', 'utf8mb4_0900_as_cs');
        $asAudit = app(FacilitySchemaLengthAudit::class)->auditPreMigration(null, ['rooms']);
        $this->assertSame([], $asAudit['collision_risks']);

        app('migrator')->runPending($upgradeFiles);
        $this->assertFalse(Schema::hasTable('rooms'));
        $this->assertTrue(Schema::hasTable('ref_kamar'));
        $this->assertSame(4, DB::table('ref_kamar')->count());
    }

    public function test_upgrade_halts_on_trailing_space_room_code_collisions_under_pad_space_collation(): void
    {
        $upgradeFiles = $this->preparePreUpgradeFacilitySchema();
        $now = '2026-12-01 08:00:00';

        DB::table('buildings')->insert(['id' => 1, 'name' => 'Gedung A', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('floors')->insert(['id' => 1, 'building_id' => 1, 'name' => 'Lantai 1', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('wards')->insert(['id' => 1, 'floor_id' => 1, 'name' => 'Bangsal A', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('room_classes')->insert(['id' => 1, 'code' => 'VIP', 'name' => 'VIP', 'price' => 100000, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('rooms')->insert([
            [
                'id' => 1,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'KMR-01',
                'name' => 'Kamar 01 Polos',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 2,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'KMR-01  ',
                'name' => 'Kamar 01 Spasi Akhir',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 3,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'KMR-02',
                'name' => 'Kamar 02 Pendek',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
            [
                'id' => 4,
                'ward_id' => 1,
                'room_class_id' => 1,
                'class_id' => 1,
                'code' => 'KMR-02    EXTRA',
                'name' => 'Kamar 02 Potong Spasi',
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ],
        ]);
        DB::table('beds')->insert([
            'id' => 1,
            'room_id' => 1,
            'name' => 'Bed 01',
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);

        Config::set('database.connections.mysql.collation', 'utf8mb4_unicode_ci');

        $audit = app(FacilitySchemaLengthAudit::class)->auditPreMigration(null, ['rooms']);
        $this->assertCount(2, $audit['collision_risks']);
        $this->assertSame('kmr-01', $audit['collision_risks'][0]['truncated_key']);
        $this->assertSame([1, 2], $audit['collision_risks'][0]['row_ids']);
        $this->assertSame('kmr-02', $audit['collision_risks'][1]['truncated_key']);
        $this->assertSame([3, 4], $audit['collision_risks'][1]['row_ids']);

        try {
            app('migrator')->runPending($upgradeFiles);
            $this->fail('Upgrade seharusnya dihentikan akibat tabrakan spasi akhir pada kolasi PAD SPACE utf8mb4_unicode_ci.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('rooms.code', $exception->getMessage());
            $this->assertStringContainsString('kmr-01', $exception->getMessage());
            $this->assertStringContainsString('kmr-02', $exception->getMessage());
        }

        $this->assertLegacyFacilitySchemaIntact();

        // Pada kolasi NO PAD (utf8mb4_0900_ai_ci), spasi akhir tetap dibedakan.
        Config::set('database.connections.mysql.collation', 'utf8mb4_0900_ai_ci');
        $noPadAudit = app(FacilitySchemaLengthAudit::class)->auditPreMigration(null, ['rooms']);
        $this->assertSame([], $noPadAudit['collision_risks']);

        app('migrator')->runPending($upgradeFiles);
        $this->assertFalse(Schema::hasTable('rooms'));
        $this->assertTrue(Schema::hasTable('ref_kamar'));
        $this->assertSame(4, DB::table('ref_kamar')->count());
    }

    /**
     * @return array<string, string>
     */
    private function preparePreUpgradeFacilitySchema(): array
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $preUpgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name < '2026_12_02_000003',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($preUpgradeFiles);

        return array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name >= '2026_12_02_000003',
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private function assertLegacyFacilitySchemaIntact(): void
    {
        foreach (['buildings', 'floors', 'wards', 'room_classes', 'rooms', 'beds'] as $oldTable) {
            $this->assertTrue(Schema::hasTable($oldTable), "Tabel lama {$oldTable} harus tetap ada saat upgrade dihentikan.");
        }

        foreach (['ref_gedung', 'ref_lantai', 'ref_bangsal', 'ref_kelas', 'ref_kamar', 'ref_bed'] as $newTable) {
            $this->assertFalse(Schema::hasTable($newTable), "Tabel {$newTable} tidak boleh dibuat sebelum validasi tabrakan lolos.");
        }

        $bedForeignTables = array_column(Schema::getForeignKeys('beds'), 'foreign_table');
        $this->assertContains('rooms', $bedForeignTables);
    }
}
