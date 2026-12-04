<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Exceptions\LegacyConnectionUnavailableException;
use App\Models\MasterData\Building;
use App\Models\MasterData\Floor;
use App\Models\MasterData\Room;
use App\Models\MasterData\RoomClass;
use App\Models\MasterData\Ward;
use App\Models\User;
use App\Support\DeletedMarker;
use App\Support\LegacyAccess;
use App\Support\LegacyUserPermissionMapper;
use App\Support\MasterDataAuditLogger;
use App\Support\SimrsClusterConnection;
use App\Support\SimrsFacilityConnection;
use Illuminate\Database\Schema\SQLiteBuilder;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use PDO;
use PDOException;
use Tests\TestCase;

class LegacyConnectionFailureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create([
            'username' => 'legacy_failover_admin',
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreInMemoryLegacyConnection();
        LegacyAccess::clearCache();

        parent::tearDown();
    }

    public function test_facility_writes_halt_with_503_and_never_write_to_app_db_when_legacy_connection_fails(): void
    {
        $building = Building::factory()->create(['name' => 'Gedung Eksisting App']);
        $floor = Floor::factory()->create(['id_gedung' => $building->id, 'name' => 'Lantai App']);
        $ward = Ward::factory()->create(['id_lantai' => $floor->id, 'name' => 'Bangsal App']);
        $roomClass = RoomClass::factory()->create(['kode' => 'KLS-APP', 'name' => 'Kelas App']);
        $room = Room::factory()->create([
            'id_bangsal' => $ward->id,
            'id_kelas' => $roomClass->id,
            'kode' => 'KMR-APP1',
            'name' => 'Kamar App Awal',
        ]);

        $this->configureBrokenLegacyConnection();

        $this->actingAs($this->admin)
            ->postJson('/api/v1/master-data/buildings', [
                'name' => 'Gedung Nyasar Ke App',
            ])
            ->assertStatus(503)
            ->assertJsonPath('message', LegacyConnectionUnavailableException::DEFAULT_MESSAGE);

        $this->actingAs($this->admin)
            ->postJson('/api/v1/master-data/rooms', [
                'ward_id' => $ward->id,
                'room_class_id' => $roomClass->id,
                'code' => 'KMR-NYASAR',
                'name' => 'Kamar Nyasar Ke App',
            ])
            ->assertStatus(503)
            ->assertJsonPath('message', LegacyConnectionUnavailableException::DEFAULT_MESSAGE);

        $this->actingAs($this->admin)
            ->putJson("/api/v1/master-data/rooms/{$room->id}", [
                'ward_id' => $ward->id,
                'room_class_id' => $roomClass->id,
                'code' => 'KMR-UBAH',
                'name' => 'Kamar Diubah Saat Putus',
            ])
            ->assertStatus(503)
            ->assertJsonPath('message', LegacyConnectionUnavailableException::DEFAULT_MESSAGE);

        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/master-data/rooms/{$room->id}")
            ->assertStatus(503)
            ->assertJsonPath('message', LegacyConnectionUnavailableException::DEFAULT_MESSAGE);

        $this->actingAs($this->admin)
            ->postJson('/api/v1/master-data/beds', [
                'room_id' => $room->id,
                'name' => 'Bed Nyasar Ke App',
            ])
            ->assertStatus(503)
            ->assertJsonPath('message', LegacyConnectionUnavailableException::DEFAULT_MESSAGE);

        $this->restoreInMemoryLegacyConnection();
        LegacyAccess::clearCache();

        $this->assertSame(1, Building::query()->count());
        $this->assertSame(1, Room::query()->count());
        $this->assertDatabaseHas('ref_kamar', [
            'id' => $room->id,
            'kode' => 'KMR-APP1',
            'nama' => 'Kamar App Awal',
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);
        $this->assertDatabaseMissing('ref_gedung', ['nama' => 'Gedung Nyasar Ke App']);
        $this->assertDatabaseMissing('ref_kamar', ['kode' => 'KMR-NYASAR']);
        $this->assertDatabaseMissing('ref_bed', ['nama' => 'Bed Nyasar Ke App']);
    }

    public function test_failed_legacy_connection_does_not_cache_false_and_subsequent_recovery_writes_to_legacy(): void
    {
        $appWard = Ward::factory()->create();
        $appClass = RoomClass::factory()->create();

        // 1. Saat koneksi legacy gagal, tulis ditolak 503 tanpa meracuni cache LegacyAccess.
        $this->configureBrokenLegacyConnection();

        $this->actingAs($this->admin)
            ->postJson('/api/v1/master-data/rooms', [
                'ward_id' => $appWard->id,
                'room_class_id' => $appClass->id,
                'code' => 'KMR-OUTAGE',
                'name' => 'Kamar Saat Outage',
            ])
            ->assertStatus(503);

        // 2. Pulihkan koneksi legacy TANPA memanggil LegacyAccess::clearCache();
        //    operasi berikutnya harus kembali mengarah ke `legacy`, bukan ke DB aplikasi.
        $this->restoreHealthyFacilityLegacySchema();

        $this->actingAs($this->admin)
            ->postJson('/api/v1/master-data/rooms', [
                'ward_id' => 1,
                'room_class_id' => 1,
                'code' => 'KMR-LGCY1',
                'name' => 'Kamar Pulih Ke Legacy',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'KMR-LGCY1');

        $this->assertSame(1, DB::connection('legacy')->table('ref_kamar')->where('kode', 'KMR-LGCY1')->count());
        $this->assertDatabaseMissing('ref_kamar', ['kode' => 'KMR-LGCY1']);
        $this->assertDatabaseMissing('ref_kamar', ['kode' => 'KMR-OUTAGE']);
    }

    public function test_cached_legacy_tables_still_halt_writes_with_503_when_legacy_connection_breaks_later(): void
    {
        $this->restoreHealthyFacilityLegacySchema();

        // Request pertama berhasil mengisi cache tabel legacy (`ref_gedung`..`ref_bed` => true).
        $this->actingAs($this->admin)
            ->postJson('/api/v1/master-data/buildings', [
                'name' => 'Gedung Awal Legacy',
            ])
            ->assertCreated();

        // Simulasikan koneksi legacy putus setelah sebelumnya aktif (tanpa clearCache).
        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => storage_path('framework/testing/nonexistent_legacy_dir_999/broken.sqlite'),
            'prefix' => '',
        ]);
        DB::purge('legacy');

        $this->actingAs($this->admin)
            ->postJson('/api/v1/master-data/buildings', [
                'name' => 'Gedung Setelah Putus',
            ])
            ->assertStatus(503)
            ->assertJsonPath('message', LegacyConnectionUnavailableException::DEFAULT_MESSAGE);

        $this->assertDatabaseMissing('ref_gedung', ['nama' => 'Gedung Setelah Putus']);
    }

    public function test_schema_inspection_failure_throws_unavailable_instead_of_treating_as_missing_table(): void
    {
        DB::extend('failing_schema_legacy', static function (array $config, string $name): SQLiteConnection {
            $connection = new class(new PDO('sqlite::memory:'), ':memory:', '', $config) extends SQLiteConnection
            {
                public function getSchemaBuilder(): SQLiteBuilder
                {
                    return new class($this) extends SQLiteBuilder
                    {
                        public function hasTable($table): bool
                        {
                            throw new PDOException('SQLSTATE[HY000] [2002] Connection refused');
                        }
                    };
                }
            };
            $connection->setReconnector(static function (): void {});

            return $connection;
        });

        Config::set('database.use_direct_legacy', true);
        Config::set('database.connections.legacy', [
            'driver' => 'failing_schema_legacy',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        DB::purge('legacy');
        LegacyAccess::clearCache();

        $this->expectException(LegacyConnectionUnavailableException::class);
        SimrsClusterConnection::resolve(SimrsFacilityConnection::FACILITY_TABLES);
    }

    public function test_app_db_writes_succeed_when_legacy_mode_is_disabled_even_if_legacy_config_is_unreachable(): void
    {
        $this->configureBrokenLegacyConnection();
        Config::set('database.use_direct_legacy', false);
        LegacyAccess::clearCache();

        $this->assertNull(SimrsClusterConnection::resolve(SimrsFacilityConnection::FACILITY_TABLES));

        $this->actingAs($this->admin)
            ->postJson('/api/v1/master-data/buildings', [
                'name' => 'Gedung Mode Aplikasi',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Gedung Mode Aplikasi');

        $this->assertDatabaseHas('ref_gedung', ['nama' => 'Gedung Mode Aplikasi']);
        $this->assertDatabaseHas('master_data_audit_logs', [
            'user_id' => $this->admin->id,
            'legacy_user_id' => null,
            'path' => 'api/v1/master-data/buildings',
            'action' => 'create',
            'status_code' => 201,
        ]);
    }

    public function test_approved_local_account_keeps_its_exact_permissions_when_legacy_is_unreachable(): void
    {
        $this->restoreInMemoryLegacyConnection();
        $user = User::factory()->create([
            'username' => 'approved.local.operator',
            'role' => User::ROLE_ADMIN,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);
        $permissions = [User::PERMISSION_MASTER_DATA_READ, User::MENU_MASTER_DATA_BUILDINGS];

        $this->assertSame(0, Artisan::call('simrs:map-legacy-permissions', [
            '--approve-local' => [$user->username],
            '--grant-permissions' => $permissions,
        ]));

        $this->configureBrokenLegacyConnection();
        Log::spy();
        Cache::put('captcha_local-account', Hash::make('ABCDE'), 300);

        $login = $this->postJson('/api/v1/auth/login', [
            'username' => $user->username,
            'password' => 'password',
            'captcha_id' => 'local-account',
            'captcha_answer' => 'ABCDE',
        ])->assertOk()->assertJsonPath('data.user.permissions', $permissions);

        $this->withToken($login->json('data.token'));
        $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.permission_source', LegacyUserPermissionMapper::SOURCE_USER_ROLE)
            ->assertJsonPath('data.permissions', $permissions);
        $user->refresh();
        $this->assertTrue($user->hasPermission(User::PERMISSION_MASTER_DATA_READ));
        $this->assertTrue($user->hasMenuPermission(User::MENU_MASTER_DATA_BUILDINGS));
        $this->getJson('/api/v1/master-data/rooms')->assertForbidden();
        $this->postJson('/api/v1/master-data/provinces', ['name' => 'Tidak Diizinkan'])->assertForbidden();

        $user->update(['permissions' => []]);
        $this->getJson('/api/v1/master-data/buildings')->assertForbidden();

        $user->update(['permissions' => null]);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.permissions', null);
        $this->getJson('/api/v1/master-data/buildings')->assertForbidden();

        Log::shouldNotHaveReceived('error');
    }

    public function test_legacy_outage_never_exposes_permissions_of_accounts_pending_review_or_managed_by_simrs(): void
    {
        $this->configureBrokenLegacyConnection();

        $review = User::factory()->admin()->create([
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);
        $unverified = User::factory()->admin()->create([
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);
        $simrs = User::factory()->admin()->create([
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP,
        ]);

        $this->actingAs($review)->getJson('/api/v1/master-data/provinces')->assertForbidden();
        $this->actingAs($unverified)->getJson('/api/v1/master-data/provinces')->assertStatus(503);
        $this->actingAs($simrs)->getJson('/api/v1/master-data/provinces')->assertStatus(503);
    }

    public function test_local_master_data_audit_uses_primary_user_id_without_legacy_audit_tables(): void
    {
        config(['auth.dev_admin_username' => 'local.audit.admin']);
        $user = User::factory()->admin()->create([
            'username' => 'local.audit.admin',
            'email' => 'admin@example.com',
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);
        $this->configureBrokenLegacyConnection();
        Log::spy();

        $request = Request::create('/api/v1/master-data/provinces', 'POST');
        $request->setUserResolver(fn (): User => $user);
        MasterDataAuditLogger::record($request, 'create', 201);

        $this->assertDatabaseHas('master_data_audit_logs', [
            'user_id' => $user->id,
            'legacy_user_id' => null,
            'username' => $user->username,
            'method' => 'POST',
            'action' => 'create',
            'path' => 'api/v1/master-data/provinces',
            'status_code' => 201,
        ]);
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
    }

    private function configureBrokenLegacyConnection(): void
    {
        Config::set('database.use_direct_legacy', true);
        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => storage_path('framework/testing/nonexistent_legacy_dir_999/broken.sqlite'),
            'prefix' => '',
        ]);
        DB::purge('legacy');
        LegacyAccess::clearCache();
    }

    private function restoreInMemoryLegacyConnection(): void
    {
        Config::set('database.use_direct_legacy', true);
        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        DB::purge('legacy');
    }

    private function restoreHealthyFacilityLegacySchema(): void
    {
        $this->restoreInMemoryLegacyConnection();

        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE IF NOT EXISTS ref_gedung (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NULL, deskripsi TEXT NULL, status CHAR(1) DEFAULT "1", id_user INTEGER NULL, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE IF NOT EXISTS ref_lantai (id INTEGER PRIMARY KEY AUTOINCREMENT, id_gedung INTEGER NULL, nama VARCHAR(100) NULL, deskripsi TEXT NULL, status CHAR(1) DEFAULT "1", id_user INTEGER NULL, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE IF NOT EXISTS ref_bangsal (id INTEGER PRIMARY KEY AUTOINCREMENT, id_lantai INTEGER NULL, kode VARCHAR(10) NULL, nama VARCHAR(100) NULL, deskripsi TEXT NULL, status CHAR(1) DEFAULT "1", id_user INTEGER NULL, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE IF NOT EXISTS ref_kelas (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(50) NULL, kode VARCHAR(10) NULL, harga REAL DEFAULT 0, deskripsi VARCHAR(50) NULL, kode_aplicares VARCHAR(5) NULL, kode_sirs VARCHAR(100) NULL, status CHAR(1) DEFAULT "1", id_user INTEGER NULL, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE IF NOT EXISTS ref_kamar (id INTEGER PRIMARY KEY AUTOINCREMENT, kode VARCHAR(10) NULL, id_bangsal INTEGER NULL, id_kelas INTEGER NULL, nama VARCHAR(100) NULL, deskripsi TEXT NULL, status_update_aplicares SMALLINT DEFAULT 0, total_bed INTEGER DEFAULT 0, total_bed_terpakai INTEGER DEFAULT 0, total_bed_kosong INTEGER DEFAULT 0, status_update_sirs SMALLINT DEFAULT 0, status CHAR(1) DEFAULT "1", id_user INTEGER NULL, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE IF NOT EXISTS ref_bed (id INTEGER PRIMARY KEY AUTOINCREMENT, id_kamar INTEGER NULL, nama VARCHAR(100) NULL, deskripsi TEXT NULL, tersedia VARCHAR(20) DEFAULT "kosong", status CHAR(1) DEFAULT "1", id_user INTEGER NULL, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE IF NOT EXISTS tbl_user (id INTEGER PRIMARY KEY AUTOINCREMENT, username VARCHAR(50) NULL, deleted_at DATETIME NULL)');

        $active = DeletedMarker::ACTIVE_DATETIME;
        $legacy->table('ref_gedung')->insertOrIgnore(['id' => 1, 'nama' => 'Gedung Legacy', 'status' => '1', 'deleted_at' => $active]);
        $legacy->table('ref_lantai')->insertOrIgnore(['id' => 1, 'id_gedung' => 1, 'nama' => 'Lantai Legacy', 'status' => '1', 'deleted_at' => $active]);
        $legacy->table('ref_bangsal')->insertOrIgnore(['id' => 1, 'id_lantai' => 1, 'nama' => 'Bangsal Legacy', 'status' => '1', 'deleted_at' => $active]);
        $legacy->table('ref_kelas')->insertOrIgnore(['id' => 1, 'kode' => 'VIP', 'nama' => 'VIP Legacy', 'harga' => 100000, 'status' => '1', 'deleted_at' => $active]);
        $legacy->table('tbl_user')->insertOrIgnore(['id' => 99, 'username' => 'legacy_failover_admin', 'deleted_at' => $active]);
    }
}
