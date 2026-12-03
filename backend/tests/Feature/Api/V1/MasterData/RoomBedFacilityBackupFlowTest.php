<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Enums\ActiveFlag;
use App\Models\User;
use App\Support\DeletedMarker;
use App\Support\LegacyAccess;
use App\Support\SimrsFacilityBackupImporter;
use App\Support\SimrsFacilityConnection;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomBedFacilityBackupFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $backupSqlPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->admin()->create([
            'username' => 'facility_admin',
        ]);
        $this->backupSqlPath = base_path('../database/backup_db_simrs_masking-202609101406.sql');
    }

    protected function tearDown(): void
    {
        LegacyAccess::clearCache();
        parent::tearDown();
    }

    public function test_unified_flow_when_backup_copy_is_restored_in_legacy_connection(): void
    {
        if (! is_file($this->backupSqlPath)) {
            $this->markTestSkipped('File backup SQL lokal tidak ditemukan di database/backup_db_simrs_masking-202609101406.sql.');
        }

        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        DB::purge('legacy');
        LegacyAccess::clearCache();

        $legacy = DB::connection('legacy');
        $this->createSimrsBackupSchema($legacy);

        $counts = app(SimrsFacilityBackupImporter::class)->importFromSqlFile($this->backupSqlPath, 'legacy');
        $this->assertGreaterThanOrEqual(27, $counts['ref_kamar']);
        $this->assertGreaterThanOrEqual(95, $counts['ref_bed']);
        $this->assertGreaterThanOrEqual(13, $counts['ref_bangsal']);
        $this->assertGreaterThanOrEqual(11, $counts['ref_kelas']);

        $legacy->table('tbl_user')->insert([
            'id' => 109,
            'username' => 'facility_admin',
            'nama' => 'Admin Fasilitas',
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);

        $this->assertSame('legacy', SimrsFacilityConnection::name());

        try {
            $this->assertUnifiedBackupCrudAndBedSelection('legacy', 109);
        } finally {
            foreach (['log_user', 'tbl_user', 'ref_bed', 'ref_kamar', 'ref_kelas', 'ref_bangsal', 'ref_lantai', 'ref_gedung'] as $table) {
                $legacy->statement("DROP TABLE IF EXISTS {$table}");
            }
            LegacyAccess::clearCache();
        }
    }

    public function test_unified_flow_when_backup_is_imported_into_default_connection_via_artisan_command(): void
    {
        if (! is_file($this->backupSqlPath)) {
            $this->markTestSkipped('File backup SQL lokal tidak ditemukan di database/backup_db_simrs_masking-202609101406.sql.');
        }

        Config::set('simrs.legacy_enabled', false);
        LegacyAccess::clearCache();

        $this->assertNull(SimrsFacilityConnection::name());

        $this->artisan('simrs:import-facilities', ['--path' => $this->backupSqlPath])
            ->assertExitCode(0);

        // Jalankan ulang untuk memastikan impor dari salinan backup bersifat idempoten.
        $this->artisan('simrs:import-facilities', ['--path' => $this->backupSqlPath])
            ->assertExitCode(0);

        $this->assertUnifiedBackupCrudAndBedSelection(null);
    }

    private function assertUnifiedBackupCrudAndBedSelection(?string $connection, ?int $expectedLegacyUserId = null): void
    {
        // 1. Kamar lama dan bed lama dari backup muncul pada listing, sedangkan yang terhapus tidak muncul.
        $roomsResponse = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/rooms?per_page=-1')
            ->assertOk();

        $rooms = collect($roomsResponse->json('data'));
        $roomIds = $rooms->pluck('id')->all();
        $this->assertCount(25, $rooms);
        $this->assertContains(12, $roomIds);
        $this->assertNotContains(7, $roomIds);
        $this->assertNotContains(25, $roomIds);
        $this->assertSame('Ruang Isolasi 1', $rooms->firstWhere('id', 12)['name'] ?? null);

        $bedsBeforeResponse = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/beds?per_page=-1')
            ->assertOk();
        $this->assertCount(92, collect($bedsBeforeResponse->json('data')));

        // Bangsal & Kelas dari backup tersedia di sumber yang sama dan bisa dipilih untuk Kamar baru.
        $wardsResponse = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/wards?per_page=-1')
            ->assertOk();
        $classesResponse = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/room-classes/options')
            ->assertOk();

        $wardId = collect($wardsResponse->json('data'))->firstWhere('id', 3)['id'] ?? null;
        $roomClassId = collect($classesResponse->json('data'))->firstWhere('id', 1)['id'] ?? null;
        $this->assertSame(3, $wardId);
        $this->assertSame(1, $roomClassId);

        // 2. Buat Kamar baru memakai Bangsal & Kelas dari backup, lalu pastikan masuk ke sumber yang sama.
        $createRoomResponse = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $wardId,
            'room_class_id' => $roomClassId,
            'code' => 'KMR-BKP1',
            'name' => 'Kamar Backup Terpadu',
            'description' => 'Dibuat di atas salinan data backup SIMRS',
        ]);

        $createRoomResponse->assertCreated()
            ->assertJsonPath('data.ward_id', $wardId)
            ->assertJsonPath('data.room_class_id', $roomClassId)
            ->assertJsonPath('data.ward.id', $wardId)
            ->assertJsonPath('data.room_class.id', $roomClassId);

        $newRoomId = (int) $createRoomResponse->json('data.id');
        $this->assertGreaterThan(27, $newRoomId);

        if ($connection === 'legacy') {
            $this->assertSame(0, DB::connection()->table('ref_kamar')->count());
        }

        // 3. Kamar baru langsung muncul pada endpoint `/options` dan listing penuh (`per_page=-1`).
        $roomDropdownOptions = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/rooms/options')
            ->assertOk();
        $this->assertNotNull(collect($roomDropdownOptions->json('data'))->firstWhere('id', $newRoomId));

        $wardDropdownOptions = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/wards/options')
            ->assertOk();
        $this->assertNotNull(collect($wardDropdownOptions->json('data'))->firstWhere('id', $wardId));

        $roomOptionsAfterCreate = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/rooms?per_page=-1')
            ->assertOk();

        $selectedOption = collect($roomOptionsAfterCreate->json('data'))->firstWhere('id', $newRoomId);
        $this->assertNotNull($selectedOption);
        $this->assertSame('Kamar Backup Terpadu', $selectedOption['name']);

        // Buat Bed memilih Kamar baru tersebut.
        $createBedResponse = $this->actingAs($this->user)->postJson('/api/v1/master-data/beds', [
            'room_id' => $newRoomId,
            'name' => 'Bed Terpadu 01',
            'description' => 'Bed pada kamar baru hasil backup',
        ]);

        $createBedResponse->assertCreated()
            ->assertJsonPath('data.room_id', $newRoomId)
            ->assertJsonPath('data.room.id', $newRoomId)
            ->assertJsonPath('data.room.ward.id', $wardId)
            ->assertJsonPath('data.room.room_class.id', $roomClassId);

        $newBedId = (int) $createBedResponse->json('data.id');
        $expectedBedAttrs = [
            'id' => $newBedId,
            'id_kamar' => $newRoomId,
            'nama' => 'Bed Terpadu 01',
            'status' => ActiveFlag::Active->value,
        ];
        if ($expectedLegacyUserId !== null) {
            $expectedBedAttrs['id_user'] = $expectedLegacyUserId;
        }
        $this->assertDatabaseHas('ref_bed', $expectedBedAttrs, $connection);

        // 4. Menghapus Kamar yang masih berisi Bed harus mengembalikan 422 — baik Kamar baru maupun Kamar lama backup.
        $this->actingAs($this->user)
            ->deleteJson('/api/v1/master-data/rooms/12')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Kamar tidak dapat dihapus karena masih digunakan oleh data tempat tidur (bed).');

        $this->assertDatabaseHas('ref_kamar', [
            'id' => 12,
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ], $connection);

        $this->actingAs($this->user)
            ->deleteJson("/api/v1/master-data/rooms/{$newRoomId}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Kamar tidak dapat dihapus karena masih digunakan oleh data tempat tidur (bed).');

        $this->assertDatabaseHas('ref_kamar', [
            'id' => $newRoomId,
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ], $connection);

        // Setelah Bed dihapus, Kamar baru baru boleh dihapus (204).
        $this->actingAs($this->user)
            ->deleteJson("/api/v1/master-data/beds/{$newBedId}")
            ->assertNoContent();

        $this->actingAs($this->user)
            ->deleteJson("/api/v1/master-data/rooms/{$newRoomId}")
            ->assertNoContent();

        $this->assertDatabaseHas('ref_kamar', [
            'id' => $newRoomId,
            'status' => ActiveFlag::Inactive->value,
        ], $connection);
    }

    private function createSimrsBackupSchema(ConnectionInterface $legacy): void
    {
        $legacy->statement('
            CREATE TABLE ref_gedung (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(100) NULL,
                deskripsi TEXT NULL,
                status VARCHAR(1) NOT NULL DEFAULT "1",
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                deleted_at DATETIME NOT NULL DEFAULT "0000-00-00 00:00:00",
                id_user INTEGER NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_lantai (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_gedung INTEGER NULL,
                nama VARCHAR(100) NULL,
                deskripsi TEXT NULL,
                status VARCHAR(1) NOT NULL DEFAULT "1",
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                deleted_at DATETIME NOT NULL DEFAULT "0000-00-00 00:00:00",
                id_user INTEGER NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_bangsal (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_lantai INTEGER NULL,
                kode VARCHAR(10) NULL,
                nama VARCHAR(100) NULL,
                deskripsi TEXT NULL,
                status VARCHAR(1) NOT NULL DEFAULT "1",
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                deleted_at DATETIME NOT NULL DEFAULT "0000-00-00 00:00:00",
                id_user INTEGER NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_kelas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(50) NULL,
                deskripsi VARCHAR(50) NULL,
                harga DECIMAL(10,0) NULL,
                status VARCHAR(1) NOT NULL DEFAULT "1",
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                deleted_at DATETIME NOT NULL DEFAULT "0000-00-00 00:00:00",
                id_user INTEGER NULL,
                kode_aplicares VARCHAR(5) NULL,
                kode VARCHAR(10) NULL,
                kode_sirs VARCHAR(100) NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_kamar (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode VARCHAR(10) NULL,
                id_bangsal INTEGER NULL,
                id_kelas INTEGER NULL,
                nama VARCHAR(100) NULL,
                deskripsi TEXT NULL,
                status VARCHAR(1) NOT NULL DEFAULT "1",
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                deleted_at DATETIME NOT NULL DEFAULT "0000-00-00 00:00:00",
                id_user INTEGER NULL,
                status_update_aplicares SMALLINT NULL DEFAULT 0,
                total_bed INTEGER NULL,
                total_bed_terpakai INTEGER NULL,
                total_bed_kosong INTEGER NULL,
                status_update_sirs SMALLINT NULL DEFAULT 0
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_bed (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_kamar INTEGER NULL,
                nama VARCHAR(100) NULL,
                deskripsi TEXT NULL,
                tersedia VARCHAR(20) NULL DEFAULT "kosong",
                status VARCHAR(1) NOT NULL DEFAULT "1",
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL,
                deleted_at DATETIME NOT NULL DEFAULT "0000-00-00 00:00:00",
                id_user INTEGER NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE tbl_user (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username VARCHAR(50) NOT NULL,
                nama VARCHAR(100) NULL,
                status VARCHAR(1) DEFAULT "1",
                deleted_at DATETIME NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE log_user (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                waktu DATETIME NULL,
                user VARCHAR(100) NULL,
                role VARCHAR(50) NULL,
                log TEXT NULL,
                deleted_at DATETIME NULL,
                status INTEGER DEFAULT 1
            )
        ');
    }
}
