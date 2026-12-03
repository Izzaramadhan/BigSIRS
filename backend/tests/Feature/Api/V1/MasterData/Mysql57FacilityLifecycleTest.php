<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Models\MasterData\Bed;
use App\Models\MasterData\Room;
use App\Models\User;
use App\Support\DeletedMarker;
use App\Support\LegacyAccess;
use App\Support\LegacyUserPermissionMapper;
use App\Support\SimrsFacilityConnection;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Verifikasi siklus hidup Kamar & Fasilitas langsung pada MySQL 5.7.44:
 * instalasi dari nol, upgrade dari skema pra-000003, operasi terhadap backup SIMRS live,
 * serta impor idempoten ke database aplikasi.
 */
class Mysql57FacilityLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped(
                'Pengujian MySQL 5.7 memerlukan koneksi DB_CONNECTION=mysql (mis. phpunit.mysql57.xml atau service mysql57).'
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
        try {
            $legacy = DB::connection('legacy');
            while ($legacy->transactionLevel() > 0) {
                $legacy->rollBack();
            }
        } catch (\Throwable) {
            // Abaikan saat koneksi legacy tidak aktif atau sqlite in-memory.
        }

        Config::set('simrs.legacy_enabled', false);
        DB::purge('legacy');
        LegacyAccess::clearCache();
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    public function test_fresh_install_from_zero_on_mysql_57_enforces_simrs_schema_optional_room_code_and_dual_menu_auth(): void
    {
        $this->recreateFreshAppDatabase();

        $this->assertSame('mysql', SimrsFacilityConnection::resolvedConnectionName());

        foreach (['ref_gedung', 'ref_lantai', 'ref_bangsal', 'ref_kelas', 'ref_kamar', 'ref_bed'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} harus terbentuk dari migrasi fresh MySQL 5.7.");
        }

        foreach (['buildings', 'floors', 'wards', 'room_classes', 'rooms', 'beds'] as $legacyLaravelTable) {
            $this->assertFalse(Schema::hasTable($legacyLaravelTable), "Tabel {$legacyLaravelTable} tidak boleh ada pada skema tunggal.");
        }

        $showCreate = (array) DB::selectOne('SHOW CREATE TABLE `ref_kamar`');
        $createSql = (string) ($showCreate['Create Table'] ?? array_values($showCreate)[1] ?? '');
        $this->assertStringContainsString('ENGINE=InnoDB', $createSql);
        $this->assertMatchesRegularExpression('/`kode`\s+varchar\(10\)\b[^,\n]*DEFAULT NULL/i', $createSql);

        $this->assertSame(50, $this->columnMaxLength('ref_kelas', 'nama'));
        $this->assertSame(5, $this->columnMaxLength('ref_kelas', 'kode_aplicares'));

        $admin = User::factory()->admin()->create([
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);

        // 1. Otorisasi ganda: action tanpa menu -> 403, menu tanpa action -> 403.
        $actionOnlyUser = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_READ,
            User::PERMISSION_MASTER_DATA_WRITE,
            User::PERMISSION_MASTER_DATA_OPTIONS,
        ])->create(['permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE]);

        $menuOnlyUser = User::factory()->withPermissions([
            User::MENU_MASTER_DATA_ROOMS,
        ])->create(['permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE]);

        $this->actingAs($actionOnlyUser)->getJson('/api/v1/master-data/rooms')->assertForbidden();
        $this->actingAs($actionOnlyUser)->getJson('/api/v1/master-data/rooms/options')->assertForbidden();
        $this->actingAs($menuOnlyUser)->getJson('/api/v1/master-data/rooms')->assertForbidden();

        // 2. Bangun hierarki lengkap via API dan uji Room dengan `code` opsional.
        $buildingId = (int) $this->actingAs($admin)->postJson('/api/v1/master-data/buildings', [
            'name' => 'Gedung Instalasi 57',
            'status' => 1,
        ])->assertCreated()->json('data.id');

        $floorId = (int) $this->actingAs($admin)->postJson('/api/v1/master-data/floors', [
            'building_id' => $buildingId,
            'name' => 'Lantai 1',
            'status' => 1,
        ])->assertCreated()->json('data.id');

        $wardId = (int) $this->actingAs($admin)->postJson('/api/v1/master-data/wards', [
            'floor_id' => $floorId,
            'name' => 'Bangsal Mawar',
            'status' => 1,
        ])->assertCreated()->json('data.id');

        $classId = (int) $this->actingAs($admin)->postJson('/api/v1/master-data/room-classes', [
            'name' => 'Kelas I',
            'code' => 'KLS-1',
            'price' => 250000,
            'status' => 1,
        ])->assertCreated()->json('data.id');

        $roomWithoutNullCodeId = (int) $this->actingAs($admin)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $wardId,
            'room_class_id' => $classId,
            'code' => null,
            'name' => 'Kamar Mawar 01',
            'status' => 1,
        ])->assertCreated()->assertJsonPath('data.code', null)->json('data.id');

        $roomWithoutBlankCodeId = (int) $this->actingAs($admin)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $wardId,
            'room_class_id' => $classId,
            'code' => '   ',
            'name' => 'Kamar Mawar 02',
            'status' => 1,
        ])->assertCreated()->assertJsonPath('data.code', null)->json('data.id');

        $this->assertNull(DB::table('ref_kamar')->where('id', $roomWithoutNullCodeId)->value('kode'));
        $this->assertNull(DB::table('ref_kamar')->where('id', $roomWithoutBlankCodeId)->value('kode'));

        // Kode non-kosong tetap unik di antara kamar aktif.
        $codedRoomId = (int) $this->actingAs($admin)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $wardId,
            'room_class_id' => $classId,
            'code' => 'KMR-57',
            'name' => 'Kamar Mawar 03',
            'status' => 1,
        ])->assertCreated()->json('data.id');

        $this->actingAs($admin)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $wardId,
            'room_class_id' => $classId,
            'code' => 'KMR-57',
            'name' => 'Kamar Duplikat',
            'status' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['code']);

        $this->actingAs($admin)->putJson("/api/v1/master-data/rooms/{$codedRoomId}", [
            'ward_id' => $wardId,
            'room_class_id' => $classId,
            'code' => '',
            'name' => 'Kamar Mawar 03',
            'status' => 1,
        ])->assertOk()->assertJsonPath('data.code', null);

        // 3. Multi-menu OR pada /options.
        $bedOperator = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_OPTIONS,
            User::MENU_MASTER_DATA_BEDS,
        ])->create(['permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE]);

        $this->actingAs($bedOperator)->getJson('/api/v1/master-data/rooms/options')
            ->assertOk()
            ->assertJsonCount(3, 'data');
        $this->actingAs($bedOperator)->getJson('/api/v1/master-data/wards/options')->assertForbidden();
        $this->actingAs($bedOperator)->getJson('/api/v1/master-data/rooms')->assertForbidden();

        // 4. Bed + proteksi hapus kamar + soft delete marker MySQL 5.7.
        $bedId = (int) $this->actingAs($admin)->postJson('/api/v1/master-data/beds', [
            'room_id' => $codedRoomId,
            'name' => 'Bed A',
            'availability' => 'kosong',
            'status' => 1,
        ])->assertCreated()->json('data.id');

        $this->actingAs($admin)->deleteJson("/api/v1/master-data/rooms/{$codedRoomId}")->assertUnprocessable();
        $this->actingAs($admin)->deleteJson("/api/v1/master-data/beds/{$bedId}")->assertNoContent();
        $this->actingAs($admin)->deleteJson("/api/v1/master-data/rooms/{$codedRoomId}")->assertNoContent();

        $deletedRoom = DB::table('ref_kamar')->where('id', $codedRoomId)->first();
        $this->assertSame('0', (string) $deletedRoom->status);
        $this->assertFalse(DeletedMarker::isActiveValue($deletedRoom->deleted_at));

        // 5. Batas query index & options bebas N+1.
        DB::enableQueryLog();
        $this->actingAs($admin)->getJson('/api/v1/master-data/rooms?per_page=15')->assertOk();
        $indexQueryCount = count(DB::getQueryLog());
        DB::flushQueryLog();

        $this->actingAs($admin)->getJson('/api/v1/master-data/rooms/options')->assertOk();
        $optionsQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(8, $indexQueryCount, 'Endpoint index kamar harus tetap eager-loaded tanpa N+1.');
        $this->assertLessThanOrEqual(5, $optionsQueryCount, 'Endpoint options kamar harus ringan.');
    }

    public function test_upgrade_from_populated_pre_simrs_schema_on_mysql_57_preserves_data_and_optional_room_code(): void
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

        foreach (['buildings', 'floors', 'wards', 'room_classes', 'rooms', 'beds'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel pra-upgrade {$table} harus tersedia sebelum migrasi 000003.");
        }

        $now = '2026-12-01 09:00:00';
        $buildingId = DB::table('buildings')->insertGetId([
            'name' => 'Gedung Anggrek Upgrade',
            'description' => 'Data pra-upgrade',
            'status' => 1,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $floorId = DB::table('floors')->insertGetId([
            'building_id' => $buildingId,
            'name' => 'Lantai 2',
            'description' => null,
            'status' => 1,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $wardId = DB::table('wards')->insertGetId([
            'floor_id' => $floorId,
            'code' => 'ANG-2',
            'name' => 'Bangsal Anggrek',
            'description' => null,
            'status' => 1,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $classId = DB::table('room_classes')->insertGetId([
            'code' => 'VIP',
            'name' => 'VIP Upgrade',
            'description' => 'Kelas VIP',
            'price' => 500000,
            'status' => 1,
            'is_active' => true,
            'aplicare_code' => 'VIP1',
            'sirs_code' => 'SIRS-VIP',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $roomId = DB::table('rooms')->insertGetId([
            'ward_id' => $wardId,
            'class_id' => $classId,
            'code' => 'ANG-201',
            'name' => 'Kamar Anggrek 201',
            'description' => null,
            'status' => 1,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $bedId = DB::table('beds')->insertGetId([
            'room_id' => $roomId,
            'name' => 'Bed 201-A',
            'description' => null,
            'availability' => 'kosong',
            'status' => 1,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Admin bawaan sebelum upgrade (izin menu wildcard sudah termasuk atau diselaraskan).
        $adminId = DB::table('users')->insertGetId([
            'name' => 'Administrator',
            'username' => 'admin',
            'email' => 'admin@example.com',
            'role' => User::ROLE_ADMIN,
            'permissions' => json_encode(User::ADMIN_DEFAULT_PERMISSIONS, JSON_THROW_ON_ERROR),
            'password' => bcrypt('secret123'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $pendingUpgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name >= '2026_12_02_000003',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($pendingUpgradeFiles);

        $migratedRoom = DB::table('ref_kamar')->where('id', $roomId)->first();
        $migratedBed = DB::table('ref_bed')->where('id', $bedId)->first();

        $this->assertNotNull($migratedRoom);
        $this->assertSame('ANG-201', $migratedRoom->kode);
        $this->assertSame($wardId, (int) $migratedRoom->id_bangsal);
        $this->assertSame($classId, (int) $migratedRoom->id_kelas);
        $this->assertNotNull($migratedBed);
        $this->assertSame($roomId, (int) $migratedBed->id_kamar);

        $admin = User::query()->findOrFail($adminId);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $admin->permission_source);

        // Setelah upgrade di MySQL 5.7, CRUD kamar tanpa `code` tetap berjalan mulus.
        $this->actingAs($admin)->getJson('/api/v1/master-data/rooms')
            ->assertOk()
            ->assertJsonPath('data.0.id', $roomId)
            ->assertJsonPath('data.0.code', 'ANG-201');

        $this->actingAs($admin)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $wardId,
            'room_class_id' => $classId,
            'name' => 'Kamar Anggrek Tanpa Kode',
            'status' => 1,
        ])->assertCreated()->assertJsonPath('data.code', null);
    }

    public function test_live_simrs_backup_on_mysql_57_supports_crud_and_menu_privilege_sync(): void
    {
        $legacySchemaReady = Schema::connection('legacy')->hasTable('ref_kamar')
            && Schema::connection('legacy')->hasTable('tbl_user_access_privileges')
            && Schema::connection('legacy')->hasTable('tbl_user_modul');

        if (! $legacySchemaReady) {
            if (filter_var(env('REQUIRE_MYSQL_57', false), FILTER_VALIDATE_BOOLEAN)) {
                $this->fail('Database backup simrs_legacy_test belum ter-restore penuh untuk uji live MySQL 5.7.');
            }

            $this->markTestSkipped('Koneksi legacy MySQL belum memiliki tabel backup SIMRS (simrs_legacy_test).');
        }

        $this->recreateFreshAppDatabase();
        Config::set('simrs.legacy_enabled', true);
        LegacyAccess::clearCache();

        $this->assertSame('legacy', SimrsFacilityConnection::resolvedConnectionName());

        // Uji sinkronisasi menu SIMRS (`tbl_user_access_privileges` + `tbl_user_modul`) memakai grup nyata dari backup.
        $legacy = DB::connection('legacy');
        $legacy->beginTransaction();

        try {
            $suffix = Str::lower(Str::random(6));
            $simrsAdminUsername = "simrs.admin.{$suffix}";
            $simrsNurseUsername = "simrs.nurse.{$suffix}";

            $nowTimestamp = now()->format('Y-m-d H:i:s');
            $legacyAdminId = $legacy->table('tbl_user')->insertGetId([
                'nama' => "Admin Simrs {$suffix}",
                'username' => $simrsAdminUsername,
                'password' => md5('secret'),
                'status' => '1',
                'is_active' => 1,
                'id_user' => 1,
                'created_at' => $nowTimestamp,
                'updated_at' => $nowTimestamp,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            ]);
            $legacyNurseId = $legacy->table('tbl_user')->insertGetId([
                'nama' => "Perawat Simrs {$suffix}",
                'username' => $simrsNurseUsername,
                'password' => md5('secret'),
                'status' => '1',
                'is_active' => 1,
                'id_user' => 1,
                'created_at' => $nowTimestamp,
                'updated_at' => $nowTimestamp,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            ]);

            $legacy->table('tbl_user_privileges')->insert([
                [
                    'nama' => '',
                    'id_user' => $legacyAdminId,
                    'id_user_group' => 1, // grup 'admin' nyata dari backup (memegang modul 11,16,17,18,19,20)
                    'is_default' => 1,
                    'status' => 1,
                    'created_at' => $nowTimestamp,
                    'updated_at' => $nowTimestamp,
                    'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
                ],
                [
                    'nama' => '',
                    'id_user' => $legacyNurseId,
                    'id_user_group' => 17, // grup 'Perawat' aktif nyata dari backup (memegang menu kamar/bed, bukan izin CRUD admin)
                    'is_default' => 1,
                    'status' => 1,
                    'created_at' => $nowTimestamp,
                    'updated_at' => $nowTimestamp,
                    'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
                ],
            ]);

            $simrsAdmin = User::factory()->create([
                'username' => $simrsAdminUsername,
                'role' => User::ROLE_USER,
                'permissions' => null,
            ]);
            $simrsNurse = User::factory()->create([
                'username' => $simrsNurseUsername,
                'role' => User::ROLE_USER,
                'permissions' => null,
            ]);

            $mapper = app(LegacyUserPermissionMapper::class);
            $mapper->syncUser($simrsAdmin);
            $mapper->syncUser($simrsNurse);

            $simrsAdmin->refresh();
            $simrsNurse->refresh();

            $this->assertSame(User::ROLE_ADMIN, $simrsAdmin->role);
            foreach (User::MASTER_DATA_FACILITY_MENUS as $facilityMenu) {
                $this->assertContains($facilityMenu, $simrsAdmin->permissions ?? [], "Admin SIMRS harus menerima {$facilityMenu}.");
            }

            $this->assertSame('nurse', $simrsNurse->role);
            $this->assertContains(User::MENU_MASTER_DATA_ROOMS, $simrsNurse->permissions ?? []);
            $this->assertNotContains(User::PERMISSION_MASTER_DATA_READ, $simrsNurse->permissions ?? []);

            // Perawat tetap ditolak pada endpoint master-data rooms karena tidak memegang action permission, tetapi boleh lookup.
            $this->actingAs($simrsNurse)->getJson('/api/v1/master-data/rooms')->assertForbidden();
            $this->actingAs($simrsNurse)->getJson('/api/v1/lookups/rooms')->assertOk();

            // Admin SIMRS dapat membaca data nyata backup (termasuk kamar ID 17 dengan kode NULL) tanpa error.
            $roomsResponse = $this->actingAs($simrsAdmin)->getJson('/api/v1/master-data/rooms?per_page=100')->assertOk();
            $row17 = collect($roomsResponse->json('data'))->firstWhere('id', 17);
            if ($row17 !== null) {
                $this->assertNull($row17['code']);
            }

            // Uji siklus CRUD langsung terhadap koneksi legacy MySQL 5.7 (di-rollback di finally).
            $buildingId = (int) $this->actingAs($simrsAdmin)->postJson('/api/v1/master-data/buildings', [
                'name' => "Gedung Live 57 {$suffix}",
                'status' => 1,
            ])->assertCreated()->json('data.id');

            $floorId = (int) $this->actingAs($simrsAdmin)->postJson('/api/v1/master-data/floors', [
                'building_id' => $buildingId,
                'name' => "Lantai Live {$suffix}",
                'status' => 1,
            ])->assertCreated()->json('data.id');

            $wardId = (int) $this->actingAs($simrsAdmin)->postJson('/api/v1/master-data/wards', [
                'floor_id' => $floorId,
                'name' => "Bangsal Live {$suffix}",
                'status' => 1,
            ])->assertCreated()->json('data.id');

            $classId = (int) $this->actingAs($simrsAdmin)->postJson('/api/v1/master-data/room-classes', [
                'name' => "Kls {$suffix}",
                'code' => strtoupper(substr($suffix, 0, 6)),
                'price' => 125000,
                'status' => 1,
            ])->assertCreated()->json('data.id');

            $roomId = (int) $this->actingAs($simrsAdmin)->postJson('/api/v1/master-data/rooms', [
                'ward_id' => $wardId,
                'room_class_id' => $classId,
                'name' => "Kamar Live {$suffix}",
                'status' => 1,
            ])->assertCreated()->assertJsonPath('data.code', null)->json('data.id');

            $bedId = (int) $this->actingAs($simrsAdmin)->postJson('/api/v1/master-data/beds', [
                'room_id' => $roomId,
                'name' => "Bed Live {$suffix}",
                'availability' => 'kosong',
                'status' => 1,
            ])->assertCreated()->json('data.id');

            $this->actingAs($simrsAdmin)->getJson("/api/v1/master-data/beds/{$bedId}")->assertOk();
        } finally {
            while ($legacy->transactionLevel() > 0) {
                $legacy->rollBack();
            }
        }
    }

    public function test_idempotent_backup_import_into_mysql_57_app_database(): void
    {
        if (! Schema::connection('legacy')->hasTable('ref_kamar')) {
            if (filter_var(env('REQUIRE_MYSQL_57', false), FILTER_VALIDATE_BOOLEAN)) {
                $this->fail('Tabel backup simrs_legacy_test belum tersedia untuk uji simrs:import-facilities.');
            }

            $this->markTestSkipped('Koneksi legacy MySQL belum memiliki data backup untuk diimpor.');
        }

        $this->recreateFreshAppDatabase();
        Config::set('simrs.legacy_enabled', true);
        LegacyAccess::clearCache();

        $this->assertSame(0, Artisan::call('simrs:import-facilities', ['--from-legacy' => true]));

        foreach (['ref_gedung', 'ref_lantai', 'ref_bangsal', 'ref_kelas', 'ref_kamar', 'ref_bed'] as $table) {
            $expected = DB::connection('legacy')->table($table)->count();
            $actual = DB::table($table)->count();
            $this->assertSame($expected, $actual, "Jumlah baris impor {$table} harus persis sama dengan backup.");
        }

        // Jalankan impor kedua kali untuk membuktikan idempotensi penuh di MySQL 5.7.
        $this->assertSame(0, Artisan::call('simrs:import-facilities', ['--from-legacy' => true]));

        Config::set('simrs.legacy_enabled', false);
        LegacyAccess::clearCache();

        $admin = User::factory()->admin()->create([
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);

        $response = $this->actingAs($admin)->getJson('/api/v1/master-data/rooms?per_page=100')->assertOk();
        $row17 = collect($response->json('data'))->firstWhere('id', 17);
        $this->assertNotNull($row17);
        $this->assertNull($row17['code']);
    }

    private function recreateFreshAppDatabase(): void
    {
        Schema::dropAllTables();
        Artisan::call('migrate', ['--force' => true]);
    }

    private function columnMaxLength(string $table, string $column): int
    {
        $row = DB::selectOne(
            'SELECT CHARACTER_MAXIMUM_LENGTH AS max_len FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        return (int) ($row->max_len ?? 0);
    }
}
