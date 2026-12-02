<?php

namespace Tests\Feature\Api\V1;

use App\Models\Polyclinic;
use App\Models\User;
use App\Support\LegacyAccess;
use App\Support\LegacyUserPermissionMapper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PermissionSourceUpgradeMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        DB::purge('legacy');
        LegacyAccess::clearCache();
    }

    protected function tearDown(): void
    {
        DB::purge('legacy');
        LegacyAccess::clearCache();

        parent::tearDown();
    }

    public function test_upgrade_migration_backfills_permission_source_and_revokes_pre_upgrade_deleted_simrs_accounts(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $preUpgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name < '2026_12_02_000006',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($preUpgradeFiles);

        $this->assertFalse(Schema::hasColumn('users', 'permission_source'));

        Polyclinic::create([
            'code' => 'POLI-UPG',
            'name' => 'Poli Uji Upgrade',
            'service_type' => 'rawat-jalan',
            'is_active' => true,
        ]);

        // Siapkan skema SIMRS di legacy: hanya `dr.active.pre` yang masih ada di `tbl_user`;
        // baris `dr.deleted.pre` dan `adm.deleted.pre` sudah dihapus dari SIMRS SEBELUM upgrade.
        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE tbl_user (id INTEGER PRIMARY KEY AUTOINCREMENT, id_pegawai INTEGER NULL, nama VARCHAR(255) NULL, username VARCHAR(255) NOT NULL, status VARCHAR(5) DEFAULT "1", is_active INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_group (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, deskripsi TEXT NULL, status INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_privileges (id INTEGER PRIMARY KEY AUTOINCREMENT, id_user INTEGER NOT NULL, id_user_group INTEGER NOT NULL, status INTEGER DEFAULT 1, is_default INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->table('tbl_user_group')->insert([
            ['id' => 5, 'nama' => 'Dokter', 'deskripsi' => 'Dokter', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user')->insert([
            ['id' => 701, 'username' => 'dr.active.pre', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user_privileges')->insert([
            ['id' => 71, 'id_user' => 701, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        LegacyAccess::clearCache();

        $now = '2026-12-01 10:00:00';
        $passwordHash = Hash::make('secret123');

        $deletedDoctorId = DB::table('users')->insertGetId([
            'name' => 'Dokter Terhapus Pra-Upgrade',
            'email' => 'dr.deleted.pre@example.com',
            'username' => 'dr.deleted.pre',
            'role' => 'doctor',
            'permissions' => json_encode([User::PERMISSION_MASTER_DATA_OPTIONS], JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $deletedAdminId = DB::table('users')->insertGetId([
            'name' => 'Admin SIMRS Terhapus Pra-Upgrade',
            'email' => 'adm.deleted.pre@rs.local',
            'username' => 'adm.deleted.pre',
            'role' => User::ROLE_ADMIN,
            'permissions' => json_encode(User::MASTER_DATA_PERMISSIONS, JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $activeDoctorId = DB::table('users')->insertGetId([
            'name' => 'Dokter Aktif Pra-Upgrade',
            'email' => 'dr.active.pre@example.com',
            'username' => 'dr.active.pre',
            'role' => 'doctor',
            'permissions' => json_encode([User::PERMISSION_MASTER_DATA_OPTIONS], JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $seededAdminId = DB::table('users')->insertGetId([
            'name' => 'Administrator',
            'email' => 'admin@example.com',
            'username' => 'admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => json_encode(User::MASTER_DATA_PERMISSIONS, JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $localLockedId = DB::table('users')->insertGetId([
            'name' => 'Akun Lokal Terkunci',
            'email' => 'local.locked@example.com',
            'username' => 'local.locked',
            'role' => User::ROLE_CLINICAL,
            'permissions' => json_encode([], JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $localReaderId = DB::table('users')->insertGetId([
            'name' => 'Pembaca Eksplisit',
            'email' => 'local.reader@example.com',
            'username' => 'local.reader',
            'role' => User::ROLE_USER,
            'permissions' => json_encode([User::PERMISSION_MASTER_DATA_READ], JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $plainUserId = DB::table('users')->insertGetId([
            'name' => 'Pengguna Biasa',
            'email' => 'plain@example.com',
            'username' => 'plain.user',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Buat token sesi aktif sebelum upgrade untuk dr.deleted.pre.
        $deletedDoctor = User::query()->findOrFail($deletedDoctorId);
        $activeTokenBeforeUpgrade = $deletedDoctor->createToken('pre-upgrade-session')->plainTextToken;

        // Jalankan migrasi 2026_12_02_000006.
        $upgradeFiles = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name >= '2026_12_02_000006',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($upgradeFiles);

        $this->assertTrue(Schema::hasColumn('users', 'permission_source'));

        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP,
            DB::table('users')->where('id', $deletedDoctorId)->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP,
            DB::table('users')->where('id', $deletedAdminId)->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP,
            DB::table('users')->where('id', $activeDoctorId)->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_USER_ROLE,
            DB::table('users')->where('id', $seededAdminId)->value('permission_source'),
        );
        $this->assertNull(DB::table('users')->where('id', $localLockedId)->value('permission_source'));
        $this->assertNull(DB::table('users')->where('id', $localReaderId)->value('permission_source'));
        $this->assertNull(DB::table('users')->where('id', $plainUserId)->value('permission_source'));

        // Sesi lama dr.deleted.pre yang aktif pra-upgrade langsung dicabut saat dipakai pasca-upgrade.
        $this->getJson('/api/v1/lookups/polyclinics', [
            'Authorization' => 'Bearer '.$activeTokenBeforeUpgrade,
        ])->assertForbidden();

        $deletedDoctor->refresh();
        $this->assertSame(User::ROLE_USER, $deletedDoctor->role);
        $this->assertSame([], $deletedDoctor->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $deletedDoctor->permission_source);

        // Sinkronisasi massal juga mencabut adm.deleted.pre dan tidak menyentuh akun lokal/aktif/unmapped.
        $summary = app(LegacyUserPermissionMapper::class)->syncAll();
        $this->assertSame(1, $summary['revoked']); // adm.deleted.pre
        $this->assertSame(2, $summary['unchanged']); // dr.active.pre, dr.deleted.pre
        $this->assertSame(3, $summary['skipped']); // admin seeder, local.locked, local.reader
        $this->assertSame(1, $summary['unmapped']); // plain.user

        $deletedAdmin = User::query()->findOrFail($deletedAdminId);
        $this->assertSame(User::ROLE_USER, $deletedAdmin->role);
        $this->assertSame([], $deletedAdmin->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $deletedAdmin->permission_source);

        // Akun SIMRS aktif, admin seeder lokal, dan pembaca eksplisit lokal tetap berfungsi normal.
        Cache::put('captcha_upg-1', Hash::make('ABCD'), now()->addMinutes(5));
        $activeLogin = $this->postJson('/api/v1/auth/login', [
            'username' => 'dr.active.pre',
            'password' => 'secret123',
            'captcha_id' => 'upg-1',
            'captcha_answer' => 'ABCD',
        ])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', [
            'Authorization' => 'Bearer '.$activeLogin->json('data.token'),
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs(User::query()->findOrFail($seededAdminId))
            ->getJson('/api/v1/master-data/polyclinics')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs(User::query()->findOrFail($localReaderId))
            ->getJson('/api/v1/master-data/polyclinics')
            ->assertOk();

        $localLocked = User::query()->findOrFail($localLockedId);
        $this->assertSame(User::ROLE_CLINICAL, $localLocked->role);
        $this->assertSame([], $localLocked->permissions);
    }
}
