<?php

namespace Tests\Feature\Api\V1;

use App\Models\Polyclinic;
use App\Models\User;
use App\Support\LegacyAccess;
use App\Support\LegacyUserPermissionMapper;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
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
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    public function test_upgrade_from_7b3bd47_uses_mapping_evidence_and_flags_ambiguous_accounts_for_review(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        // Terapkan seluruh migrasi hingga 2026_12_02_000006 sesuai posisi skema commit 7b3bd47.
        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $schemaAt7b3bd47 = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name <= '2026_12_02_000006_add_permission_source_to_users_table',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($schemaAt7b3bd47);

        $this->assertTrue(Schema::hasColumn('users', 'permission_source'));
        $this->assertTrue(
            DB::table('migrations')
                ->where('migration', '2026_12_02_000006_add_permission_source_to_users_table')
                ->exists(),
        );
        $this->assertFalse(
            DB::table('migrations')
                ->where('migration', '2026_12_02_000007_backfill_permission_source_on_users_table')
                ->exists(),
        );

        $fixtures = $this->seedPreUpgradeFixtures(withNullPermissionSourceColumn: true);

        // Jalankan `php artisan migrate --force` seperti proses deploy upgrade dari 7b3bd47.
        $exitCode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $exitCode);

        $this->assertTrue(
            DB::table('migrations')
                ->where('migration', '2026_12_02_000007_backfill_permission_source_on_users_table')
                ->exists(),
        );

        $this->assertBackfillEvidenceAndReviewSafety($fixtures);

        // Migrasi ulang bersifat idempoten tanpa perubahan tambahan.
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame(0, app(LegacyUserPermissionMapper::class)->backfillPermissionSources());
    }

    public function test_upgrade_from_pre_000006_schema_runs_000006_and_000007_backfill_cleanly(): void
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

        $fixtures = $this->seedPreUpgradeFixtures(withNullPermissionSourceColumn: false);

        $exitCode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $exitCode);
        $this->assertTrue(Schema::hasColumn('users', 'permission_source'));

        $this->assertBackfillEvidenceAndReviewSafety($fixtures);
    }

    /**
     * @return array{
     *     active_doctor_id: int,
     *     disabled_doctor_id: int,
     *     seeded_admin_id: int,
     *     local_admin2_id: int,
     *     local_clinical_id: int,
     *     ambiguous_doctor_id: int,
     *     alias_deleted_doctor_id: int,
     *     local_locked_id: int,
     *     local_reader_id: int,
     *     plain_user_id: int,
     *     disabled_doctor_token: string,
     *     local_admin2_token: string,
     *     local_clinical_token: string,
     *     ambiguous_doctor_token: string,
     *     alias_deleted_doctor_token: string
     * }
     */
    private function seedPreUpgradeFixtures(bool $withNullPermissionSourceColumn): array
    {
        $this->seedUpgradePolyclinic('POLI-UPG', 'Poli Uji Upgrade');

        // Siapkan bukti SIMRS di legacy:
        // - dr.active.pre aktif di tbl_user & grup Dokter
        // - dr.disabled.pre ada di tbl_user namun dinonaktifkan (status = '0')
        // - local.admin2, local.clinical, dr.ambiguous.pre, & dr.alias.deleted tidak punya padanan di tbl_user.
        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE tbl_user (id INTEGER PRIMARY KEY AUTOINCREMENT, id_pegawai INTEGER NULL, nama VARCHAR(255) NULL, username VARCHAR(255) NOT NULL, status VARCHAR(5) DEFAULT "1", is_active INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_group (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, deskripsi TEXT NULL, status INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_privileges (id INTEGER PRIMARY KEY AUTOINCREMENT, id_user INTEGER NOT NULL, id_user_group INTEGER NOT NULL, status INTEGER DEFAULT 1, is_default INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->table('tbl_user_group')->insert([
            ['id' => 5, 'nama' => 'Dokter', 'deskripsi' => 'Dokter', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user')->insert([
            ['id' => 701, 'username' => 'dr.active.pre', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 702, 'username' => 'dr.disabled.pre', 'status' => '0', 'is_active' => 0, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user_privileges')->insert([
            ['id' => 71, 'id_user' => 701, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 72, 'id_user' => 702, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        LegacyAccess::clearCache();

        $now = '2026-12-01 10:00:00';
        $passwordHash = Hash::make('secret123');
        $sourceColumnDefault = $withNullPermissionSourceColumn ? ['permission_source' => null] : [];

        $activeDoctorId = DB::table('users')->insertGetId(array_merge([
            'name' => 'Dokter Aktif Pra-Upgrade',
            'email' => 'dr.active.pre@example.com',
            'username' => 'dr.active.pre',
            'role' => 'doctor',
            'permissions' => json_encode([User::PERMISSION_MASTER_DATA_OPTIONS], JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ], $sourceColumnDefault));

        $disabledDoctorId = DB::table('users')->insertGetId(array_merge([
            'name' => 'Dokter SIMRS Nonaktif Pra-Upgrade',
            'email' => 'dr.disabled.pre@example.com',
            'username' => 'dr.disabled.pre',
            'role' => 'doctor',
            'permissions' => json_encode([User::PERMISSION_MASTER_DATA_OPTIONS], JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ], $sourceColumnDefault));

        $seededAdminId = DB::table('users')->insertGetId(array_merge([
            'name' => 'Administrator',
            'email' => 'admin@example.com',
            'username' => 'admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => json_encode(User::MASTER_DATA_PERMISSIONS, JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ], $sourceColumnDefault));

        $localAdmin2Id = DB::table('users')->insertGetId(array_merge([
            'name' => 'Admin Lokal Tambahan',
            'email' => 'admin2@app.local',
            'username' => 'local.admin2',
            'role' => User::ROLE_ADMIN,
            'permissions' => json_encode(User::MASTER_DATA_PERMISSIONS, JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ], $sourceColumnDefault));

        $localClinicalId = DB::table('users')->insertGetId(array_merge([
            'name' => 'Akun Klinis Lokal',
            'email' => 'klinis.lokal@app.local',
            'username' => 'local.clinical',
            'role' => User::ROLE_CLINICAL,
            'permissions' => json_encode([User::PERMISSION_MASTER_DATA_OPTIONS], JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ], $sourceColumnDefault));

        $ambiguousDoctorId = DB::table('users')->insertGetId(array_merge([
            'name' => 'Dokter Dihapus Dari SIMRS Pra-Upgrade',
            'email' => 'dr.ambiguous@app.local',
            'username' => 'dr.ambiguous.pre',
            'role' => 'doctor',
            'permissions' => json_encode([User::PERMISSION_MASTER_DATA_OPTIONS], JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ], $sourceColumnDefault));

        $aliasDeletedDoctorId = DB::table('users')->insertGetId(array_merge([
            'name' => 'Dokter Alias Terhapus Dari SIMRS',
            'email' => 'dr.alias.deleted@app.local',
            'username' => 'dr.alias.deleted',
            'role' => 'Dokter',
            'permissions' => json_encode([User::PERMISSION_MASTER_DATA_OPTIONS], JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ], $sourceColumnDefault));

        $localLockedId = DB::table('users')->insertGetId(array_merge([
            'name' => 'Akun Lokal Terkunci',
            'email' => 'local.locked@example.com',
            'username' => 'local.locked',
            'role' => User::ROLE_CLINICAL,
            'permissions' => json_encode([], JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ], $sourceColumnDefault));

        $localReaderId = DB::table('users')->insertGetId(array_merge([
            'name' => 'Pembaca Eksplisit',
            'email' => 'local.reader@example.com',
            'username' => 'local.reader',
            'role' => User::ROLE_USER,
            'permissions' => json_encode([User::PERMISSION_MASTER_DATA_READ], JSON_THROW_ON_ERROR),
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ], $sourceColumnDefault));

        $plainUserId = DB::table('users')->insertGetId(array_merge([
            'name' => 'Pengguna Biasa',
            'email' => 'plain@example.com',
            'username' => 'plain.user',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => $passwordHash,
            'created_at' => $now,
            'updated_at' => $now,
        ], $sourceColumnDefault));

        return [
            'active_doctor_id' => $activeDoctorId,
            'disabled_doctor_id' => $disabledDoctorId,
            'seeded_admin_id' => $seededAdminId,
            'local_admin2_id' => $localAdmin2Id,
            'local_clinical_id' => $localClinicalId,
            'ambiguous_doctor_id' => $ambiguousDoctorId,
            'alias_deleted_doctor_id' => $aliasDeletedDoctorId,
            'local_locked_id' => $localLockedId,
            'local_reader_id' => $localReaderId,
            'plain_user_id' => $plainUserId,
            'disabled_doctor_token' => User::query()->findOrFail($disabledDoctorId)->createToken('pre-disabled')->plainTextToken,
            'local_admin2_token' => User::query()->findOrFail($localAdmin2Id)->createToken('pre-admin2')->plainTextToken,
            'local_clinical_token' => User::query()->findOrFail($localClinicalId)->createToken('pre-clinical')->plainTextToken,
            'ambiguous_doctor_token' => User::query()->findOrFail($ambiguousDoctorId)->createToken('pre-deleted-simrs')->plainTextToken,
            'alias_deleted_doctor_token' => User::query()->findOrFail($aliasDeletedDoctorId)->createToken('pre-alias-deleted')->plainTextToken,
        ];
    }

    /**
     * @param  array{
     *     active_doctor_id: int,
     *     disabled_doctor_id: int,
     *     seeded_admin_id: int,
     *     local_admin2_id: int,
     *     local_clinical_id: int,
     *     ambiguous_doctor_id: int,
     *     alias_deleted_doctor_id: int,
     *     local_locked_id: int,
     *     local_reader_id: int,
     *     plain_user_id: int,
     *     disabled_doctor_token: string,
     *     local_admin2_token: string,
     *     local_clinical_token: string,
     *     ambiguous_doctor_token: string,
     *     alias_deleted_doctor_token: string
     * }  $fixtures
     */
    private function assertBackfillEvidenceAndReviewSafety(array $fixtures): void
    {
        // Akun dengan bukti pemetaan SIMRS (`tbl_user`) ditetapkan `simrs_user_group`.
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP,
            DB::table('users')->where('id', $fixtures['active_doctor_id'])->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP,
            DB::table('users')->where('id', $fixtures['disabled_doctor_id'])->value('permission_source'),
        );

        // Admin seeder terverifikasi ditetapkan `user_role`.
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_USER_ROLE,
            DB::table('users')->where('id', $fixtures['seeded_admin_id'])->value('permission_source'),
        );

        // Akun tanpa padanan `tbl_user` (admin lokal tambahan, klinis lokal, maupun bekas SIMRS terhapus termasuk role alias) ditandai `needs_review`.
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            DB::table('users')->where('id', $fixtures['local_admin2_id'])->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            DB::table('users')->where('id', $fixtures['local_clinical_id'])->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            DB::table('users')->where('id', $fixtures['ambiguous_doctor_id'])->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            DB::table('users')->where('id', $fixtures['alias_deleted_doctor_id'])->value('permission_source'),
        );

        // Penanda `needs_review` menjaga role & permissions admin/klinis tersimpan agar tidak hilang sebelum ditinjau.
        $localAdmin2BeforeReview = User::query()->findOrFail($fixtures['local_admin2_id']);
        $this->assertSame(User::ROLE_ADMIN, $localAdmin2BeforeReview->role);
        $this->assertSame(User::MASTER_DATA_PERMISSIONS, $localAdmin2BeforeReview->permissions);

        // Akun terkunci / eksplisit kustom / unmapped dibiarkan null.
        $this->assertNull(DB::table('users')->where('id', $fixtures['local_locked_id'])->value('permission_source'));
        $this->assertNull(DB::table('users')->where('id', $fixtures['local_reader_id'])->value('permission_source'));
        $this->assertNull(DB::table('users')->where('id', $fixtures['plain_user_id'])->value('permission_source'));

        // Akun SIMRS yang dinonaktifkan (`dr.disabled.pre`) langsung dicabut pada sesi aktif.
        $this->getJson('/api/v1/lookups/polyclinics', [
            'Authorization' => 'Bearer '.$fixtures['disabled_doctor_token'],
        ])->assertForbidden();

        $disabledDoctor = User::query()->findOrFail($fixtures['disabled_doctor_id']);
        $this->assertSame(User::ROLE_USER, $disabledDoctor->role);
        $this->assertSame([], $disabledDoctor->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $disabledDoctor->permission_source);

        // Sinkronisasi massal dan CLI (termasuk --force) melaporkan `needs_review` tanpa mempromosikan otomatis.
        $mapper = app(LegacyUserPermissionMapper::class);
        $summary = $mapper->syncAll();
        $this->assertSame(0, $summary['updated']);
        $this->assertSame(0, $summary['revoked']);
        $this->assertSame(2, $summary['unchanged']); // dr.active.pre, dr.disabled.pre
        $this->assertSame(3, $summary['skipped']); // admin seeder, local.locked, local.reader
        $this->assertSame(1, $summary['unmapped']); // plain.user
        $this->assertSame(4, $summary['needs_review']); // local.admin2, local.clinical, dr.ambiguous.pre, dr.alias.deleted

        $forceSummary = $mapper->syncAll(dryRun: true, force: true);
        $this->assertSame(4, $forceSummary['needs_review']);

        // Jalankan CLI `--force` secara nyata; penanda `needs_review` wajib bertahan (tidak menjadi `user_role` atau `needs_review=0`).
        $this->artisan('simrs:map-legacy-permissions', ['--force' => true])
            ->expectsOutputToContain('needs_review=4')
            ->assertExitCode(0);

        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            User::query()->findOrFail($fixtures['local_admin2_id'])->permission_source,
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            User::query()->findOrFail($fixtures['ambiguous_doctor_id'])->permission_source,
        );
        // Kembalikan `local.locked` ke kosong eksplisit sebelum asersi akhir karena `--force` mengevaluasi ulang akun non-review.
        DB::table('users')->where('id', $fixtures['local_locked_id'])->update([
            'permissions' => json_encode([], JSON_THROW_ON_ERROR),
            'permission_source' => null,
        ]);

        // Selama masih `needs_review` sebelum rollout, SEMUA akun `needs_review` (termasuk akun yang dihapus dari SIMRS)
        // gagal tertutup pada `hasPermission`, akses modul `/master-data/*`, dan `/lookups/*`!
        $this->assertFalse(User::query()->findOrFail($fixtures['ambiguous_doctor_id'])->hasPermission(User::PERMISSION_MASTER_DATA_OPTIONS));
        $this->assertFalse(User::query()->findOrFail($fixtures['alias_deleted_doctor_id'])->hasPermission(User::PERMISSION_MASTER_DATA_OPTIONS));
        $this->assertFalse(User::query()->findOrFail($fixtures['local_admin2_id'])->hasPermission(User::PERMISSION_MASTER_DATA_READ));

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', [
            'Authorization' => 'Bearer '.$fixtures['ambiguous_doctor_token'],
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', [
            'Authorization' => 'Bearer '.$fixtures['alias_deleted_doctor_token'],
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/master-data/guarantors', [
            'Authorization' => 'Bearer '.$fixtures['local_admin2_token'],
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', [
            'Authorization' => 'Bearer '.$fixtures['local_clinical_token'],
        ])->assertForbidden();

        // Login ulang sebagai akun deleted-from-SIMRS juga tetap gagal tertutup mengakses lookup.
        Cache::put('captcha_upg-del', Hash::make('ABCD'), now()->addMinutes(5));
        $deletedLogin = $this->postJson('/api/v1/auth/login', [
            'username' => 'dr.ambiguous.pre',
            'password' => 'secret123',
            'captcha_id' => 'upg-del',
            'captcha_answer' => 'ABCD',
        ])->assertOk();
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $deletedLogin->json('data.user.permission_source'));

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', [
            'Authorization' => 'Bearer '.$deletedLogin->json('data.token'),
        ])->assertForbidden();

        // Gerbang pra-rollout (`--fail-on-review`) wajib gagal selama masih ada akun `needs_review`.
        $this->artisan('simrs:map-legacy-permissions', ['--dry-run' => true, '--fail-on-review' => true])
            ->expectsOutputToContain('needs_review=4')
            ->assertExitCode(1);

        // Verifikasi lokal menolak akun yang ternyata masih ada di `tbl_user` SIMRS.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['dr.active.pre'],
        ])->assertExitCode(1);

        // Selesaikan verifikasi akun `needs_review` sebelum rollout:
        // setujui admin/klinis lokal yang sah -> `user_role`, cabut bekas akun SIMRS terhapus -> `simrs_revoked`.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.admin2', 'local.clinical'],
            '--revoke-review' => ['dr.ambiguous.pre', 'dr.alias.deleted'],
            '--fail-on-review' => true,
        ])
            ->expectsOutputToContain('needs_review=0')
            ->assertExitCode(0);

        $localAdmin2AfterReview = User::query()->findOrFail($fixtures['local_admin2_id']);
        $this->assertSame(User::ROLE_ADMIN, $localAdmin2AfterReview->role);
        $this->assertSame(User::MASTER_DATA_PERMISSIONS, $localAdmin2AfterReview->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $localAdmin2AfterReview->permission_source);

        $localClinicalAfterReview = User::query()->findOrFail($fixtures['local_clinical_id']);
        $this->assertSame(User::ROLE_CLINICAL, $localClinicalAfterReview->role);
        $this->assertSame([User::PERMISSION_MASTER_DATA_OPTIONS], $localClinicalAfterReview->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $localClinicalAfterReview->permission_source);

        $revokedAmbiguous = User::query()->findOrFail($fixtures['ambiguous_doctor_id']);
        $this->assertSame(User::ROLE_USER, $revokedAmbiguous->role);
        $this->assertSame([], $revokedAmbiguous->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $revokedAmbiguous->permission_source);

        // Setelah verifikasi selesai, admin lokal & klinis lokal kembali dapat mengakses modul/lookup,
        // sedangkan akun bekas SIMRS tetap ditolak (403).
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/master-data/guarantors', [
            'Authorization' => 'Bearer '.$fixtures['local_admin2_token'],
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', [
            'Authorization' => 'Bearer '.$fixtures['local_clinical_token'],
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', [
            'Authorization' => 'Bearer '.$fixtures['ambiguous_doctor_token'],
        ])->assertForbidden();

        // Akun SIMRS aktif, admin seeder lokal, dan pembaca eksplisit lokal juga tetap berfungsi normal.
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
        $this->actingAs(User::query()->findOrFail($fixtures['seeded_admin_id']))
            ->getJson('/api/v1/master-data/guarantors')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs(User::query()->findOrFail($fixtures['local_reader_id']))
            ->getJson('/api/v1/master-data/guarantors')
            ->assertOk();

        $localLocked = User::query()->findOrFail($fixtures['local_locked_id']);
        $this->assertSame(User::ROLE_CLINICAL, $localLocked->role);
        $this->assertSame([], $localLocked->permissions);
    }

    public function test_needs_review_account_fails_closed_even_with_wildcards_and_reconciles_if_simrs_row_appears(): void
    {
        Schema::dropAllTables();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE tbl_user (id INTEGER PRIMARY KEY AUTOINCREMENT, id_pegawai INTEGER NULL, nama VARCHAR(255) NULL, username VARCHAR(255) NOT NULL, status VARCHAR(5) DEFAULT "1", is_active INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_group (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, deskripsi TEXT NULL, status INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_privileges (id INTEGER PRIMARY KEY AUTOINCREMENT, id_user INTEGER NOT NULL, id_user_group INTEGER NOT NULL, status INTEGER DEFAULT 1, is_default INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->table('tbl_user_group')->insert([
            ['id' => 5, 'nama' => 'Dokter', 'deskripsi' => 'Dokter', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        LegacyAccess::clearCache();

        $this->seedUpgradePolyclinic('POLI-NRV', 'Poli Review');

        $wildcardReviewUser = User::factory()->create([
            'username' => 'adm.wildcard.review',
            'role' => User::ROLE_ADMIN,
            'permissions' => ['*'],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        $resyncSimrsDoctor = User::factory()->create([
            'username' => 'dr.resync.review',
            'role' => 'doctor',
            'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        // Status `needs_review` wajib fail-closed walaupun permissions berisi `*`.
        $this->assertFalse($wildcardReviewUser->hasPermission(User::PERMISSION_MASTER_DATA_READ));
        $this->assertFalse($wildcardReviewUser->hasPermission(User::PERMISSION_MASTER_DATA_OPTIONS));
        $this->actingAs($wildcardReviewUser)->getJson('/api/v1/master-data/guarantors')->assertForbidden();
        $this->actingAs($wildcardReviewUser)->getJson('/api/v1/lookups/polyclinics')->assertForbidden();

        // Dry-run verifikasi tidak mengubah DB dan `--fail-on-review` tetap gagal (1).
        $this->artisan('simrs:map-legacy-permissions', [
            '--dry-run' => true,
            '--approve-local' => ['adm.wildcard.review'],
            '--fail-on-review' => true,
        ])->assertExitCode(1);
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            $wildcardReviewUser->fresh()->permission_source,
        );

        // Bahkan dengan `--force`, akun `needs_review` tanpa padanan SIMRS tidak dipromosikan otomatis menjadi `user_role`.
        $forcedResult = app(LegacyUserPermissionMapper::class)->syncUser($wildcardReviewUser, dryRun: false, force: true);
        $this->assertSame('needs_review', $forcedResult['status']);
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            $wildcardReviewUser->fresh()->permission_source,
        );

        // Bila baris SIMRS ditemukan kembali di `tbl_user`, sinkronisasi otomatis mengambil alih.
        $legacy->table('tbl_user')->insert([
            ['id' => 801, 'username' => 'dr.resync.review', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user_privileges')->insert([
            ['id' => 81, 'id_user' => 801, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($resyncSimrsDoctor)->getJson('/api/v1/lookups/polyclinics')->assertOk();
        $resyncSimrsDoctor->refresh();
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP, $resyncSimrsDoctor->permission_source);
    }

    public function test_upgrade_from_94ec9f2_reclassifies_misclassified_local_accounts_to_needs_review_and_protects_access_on_sync(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        // Terapkan migrasi hingga 000006 seperti posisi database commit 94ec9f2.
        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $schemaAt94ec9f2 = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name <= '2026_12_02_000006_add_permission_source_to_users_table',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($schemaAt94ec9f2);

        $fixtures = $this->seedPreUpgradeFixtures(withNullPermissionSourceColumn: true);

        // Simulasikan penandaan salah oleh backfill 94ec9f2: admin lokal tambahan & klinis lokal
        // telanjur ditandai `simrs_user_group` meski tidak punya padanan di `tbl_user`.
        DB::table('users')->whereIn('id', [
            $fixtures['active_doctor_id'],
            $fixtures['disabled_doctor_id'],
            $fixtures['local_admin2_id'],
            $fixtures['local_clinical_id'],
            $fixtures['ambiguous_doctor_id'],
        ])->update(['permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP]);

        DB::table('users')->where('id', $fixtures['seeded_admin_id'])
            ->update(['permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE]);

        // Jalankan `php artisan migrate --force` (menerapkan 000007 + 000008).
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        // Verifikasi `000007` memulihkan penanda salah klasifikasi `94ec9f2` menjadi `needs_review` tanpa mencabut hak,
        // sementara akun SIMRS bertautan `tbl_user` tetap `simrs_user_group`.
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP,
            DB::table('users')->where('id', $fixtures['active_doctor_id'])->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP,
            DB::table('users')->where('id', $fixtures['disabled_doctor_id'])->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            DB::table('users')->where('id', $fixtures['local_admin2_id'])->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            DB::table('users')->where('id', $fixtures['local_clinical_id'])->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            DB::table('users')->where('id', $fixtures['ambiguous_doctor_id'])->value('permission_source'),
        );

        // Sinkronisasi berikutnya (termasuk `--force`) tidak boleh mencabut `local.admin2` maupun `local.clinical`.
        $this->artisan('simrs:map-legacy-permissions', ['--force' => true])
            ->expectsOutputToContain('needs_review=4')
            ->assertExitCode(0);

        $localAdmin2 = User::query()->findOrFail($fixtures['local_admin2_id']);
        $this->assertSame(User::ROLE_ADMIN, $localAdmin2->role);
        $this->assertSame(User::MASTER_DATA_PERMISSIONS, $localAdmin2->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $localAdmin2->permission_source);

        $localClinical = User::query()->findOrFail($fixtures['local_clinical_id']);
        $this->assertSame(User::ROLE_CLINICAL, $localClinical->role);
        $this->assertSame([User::PERMISSION_MASTER_DATA_OPTIONS], $localClinical->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $localClinical->permission_source);

        // Akun SIMRS nonaktif (`dr.disabled.pre`) tetap tercabut dan akun `needs_review` tertahan fail-closed sampai diverifikasi.
        $disabledDoctor = User::query()->findOrFail($fixtures['disabled_doctor_id']);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $disabledDoctor->permission_source);
        $this->assertSame([], $disabledDoctor->permissions);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/master-data/guarantors', [
            'Authorization' => 'Bearer '.$fixtures['local_admin2_token'],
        ])->assertForbidden();

        // Konfirmasi akun lokal dan cabut bekas SIMRS -> `needs_review=0` dan akses admin lokal kembali berfungsi.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.admin2', 'local.clinical'],
            '--revoke-review' => ['dr.ambiguous.pre', 'dr.alias.deleted'],
            '--fail-on-review' => true,
        ])
            ->expectsOutputToContain('needs_review=0')
            ->assertExitCode(0);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/master-data/guarantors', [
            'Authorization' => 'Bearer '.$fixtures['local_admin2_token'],
        ])->assertOk();
    }

    public function test_upgrade_after_stale_000007_reconciles_94ec9f2_misclassification_via_000008(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        // Simulasikan database yang terlanjur mencatat 000006 (dari 94ec9f2) dan 000007 versi lama,
        // sehingga hanya 000008 yang tersisa saat upgrade.
        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $schemaAtStale000007 = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name <= '2026_12_02_000007_backfill_permission_source_on_users_table',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($schemaAtStale000007);

        $fixtures = $this->seedPreUpgradeFixtures(withNullPermissionSourceColumn: true);

        DB::table('users')->whereIn('id', [
            $fixtures['active_doctor_id'],
            $fixtures['local_admin2_id'],
            $fixtures['local_clinical_id'],
        ])->update(['permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP]);

        $this->assertFalse(
            DB::table('migrations')
                ->where('migration', '2026_12_02_000008_reconcile_misclassified_permission_source_on_users_table')
                ->exists(),
        );

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->assertTrue(
            DB::table('migrations')
                ->where('migration', '2026_12_02_000008_reconcile_misclassified_permission_source_on_users_table')
                ->exists(),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP,
            DB::table('users')->where('id', $fixtures['active_doctor_id'])->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            DB::table('users')->where('id', $fixtures['local_admin2_id'])->value('permission_source'),
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            DB::table('users')->where('id', $fixtures['local_clinical_id'])->value('permission_source'),
        );
    }

    public function test_revoke_review_checks_active_simrs_status_before_revoking_and_reports_final_status(): void
    {
        Schema::dropAllTables();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE tbl_user (id INTEGER PRIMARY KEY AUTOINCREMENT, id_pegawai INTEGER NULL, nama VARCHAR(255) NULL, username VARCHAR(255) NOT NULL, status VARCHAR(5) DEFAULT "1", is_active INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_group (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, deskripsi TEXT NULL, status INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_privileges (id INTEGER PRIMARY KEY AUTOINCREMENT, id_user INTEGER NOT NULL, id_user_group INTEGER NOT NULL, status INTEGER DEFAULT 1, is_default INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->table('tbl_user_group')->insert([
            ['id' => 5, 'nama' => 'Dokter', 'deskripsi' => 'Dokter', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user')->insert([
            ['id' => 901, 'username' => 'dr.still.active.simrs', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 902, 'username' => 'dr.disabled.simrs', 'status' => '0', 'is_active' => 0, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user_privileges')->insert([
            ['id' => 91, 'id_user' => 901, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 92, 'id_user' => 902, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        LegacyAccess::clearCache();

        $this->seedUpgradePolyclinic('POLI-REV', 'Poli Pencabutan');

        $activeSimrsReviewUser = User::factory()->create([
            'username' => 'dr.still.active.simrs',
            'role' => 'doctor',
            'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);
        $disabledSimrsReviewUser = User::factory()->create([
            'username' => 'dr.disabled.simrs',
            'role' => 'doctor',
            'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);
        $deletedSimrsReviewUser = User::factory()->create([
            'username' => 'dr.deleted.simrs',
            'role' => 'doctor',
            'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        // 1. Menjalankan `--revoke-review` pada akun yang masih punya grup aktif di SIMRS
        //    WAJIB ditolak (exit 1), melaporkan status SIMRS & status akhir akun, serta menjaga atomisitas batch.
        $this->artisan('simrs:map-legacy-permissions', [
            '--revoke-review' => ['dr.deleted.simrs', 'dr.still.active.simrs'],
        ])
            ->expectsOutputToContain('masih memiliki grup aktif di SIMRS (Dokter)')
            ->expectsOutputToContain('Status akhir akun tetap `needs_review`')
            ->doesntExpectOutputToContain('source=simrs_revoked')
            ->assertExitCode(1);

        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            $activeSimrsReviewUser->fresh()->permission_source,
        );
        $this->assertSame(
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
            $deletedSimrsReviewUser->fresh()->permission_source,
        );

        // 2. Pencabutan `--revoke-review` untuk akun yang memang nonaktif di SIMRS atau terhapus dari SIMRS berhasil
        //    dan melaporkan status akhir pasca-sinkronisasi (`role=user`, `source=simrs_revoked`).
        $this->artisan('simrs:map-legacy-permissions', [
            '--revoke-review' => ['dr.disabled.simrs', 'dr.deleted.simrs'],
        ])
            ->expectsOutputToContain('Status akhir akun `dr.disabled.simrs` pasca `--revoke-review`: sync=unchanged role=user source=simrs_revoked')
            ->expectsOutputToContain('Status akhir akun `dr.deleted.simrs` pasca `--revoke-review`: sync=unchanged role=user source=simrs_revoked')
            ->assertExitCode(0);

        $disabledSimrsReviewUser->refresh();
        $deletedSimrsReviewUser->refresh();
        $activeSimrsReviewUser->refresh();

        $this->assertSame(User::ROLE_USER, $disabledSimrsReviewUser->role);
        $this->assertSame([], $disabledSimrsReviewUser->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $disabledSimrsReviewUser->permission_source);

        $this->assertSame(User::ROLE_USER, $deletedSimrsReviewUser->role);
        $this->assertSame([], $deletedSimrsReviewUser->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $deletedSimrsReviewUser->permission_source);

        // Akun dengan grup aktif di SIMRS disinkronkan oleh `syncAll` menjadi `simrs_user_group` dan tetap aktif.
        $this->assertSame('doctor', $activeSimrsReviewUser->role);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP, $activeSimrsReviewUser->permission_source);

        $this->app['auth']->forgetGuards();
        $this->actingAs($disabledSimrsReviewUser)->getJson('/api/v1/lookups/polyclinics')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($deletedSimrsReviewUser)->getJson('/api/v1/lookups/polyclinics')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($activeSimrsReviewUser)->getJson('/api/v1/lookups/polyclinics')->assertOk();

        // 3. Jika tabel otorisasi SIMRS tidak lengkap untuk akun yang masih ada di `tbl_user`, `--revoke-review` juga ditolak.
        User::query()->whereKey($activeSimrsReviewUser->id)->update([
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);
        $legacy->statement('DROP TABLE tbl_user_group');
        LegacyAccess::clearCache();

        $this->artisan('simrs:map-legacy-permissions', [
            '--revoke-review' => ['dr.still.active.simrs'],
        ])
            ->expectsOutputToContain('tabel otorisasi SIMRS tidak lengkap')
            ->assertExitCode(1);
    }

    public function test_failed_batch_verification_keeps_all_accounts_in_needs_review_and_denies_lookup_access(): void
    {
        Schema::dropAllTables();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->seedUpgradePolyclinic('POLI-BATCH', 'Poli Batch');

        $firstClinical = User::factory()->create([
            'username' => 'batch.clinical.one',
            'role' => User::ROLE_CLINICAL,
            'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        $firstAdmin = User::factory()->create([
            'username' => 'batch.admin.one',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        // 1. Batch `--approve-local` dengan username kedua tidak ditemukan wajib gagal (exit 1)
        //    tanpa mengubah akun pertama menjadi `user_role` atau membuka akses lookup.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['batch.clinical.one', 'missing.second.account'],
        ])
            ->expectsOutputToContain('missing.second.account')
            ->doesntExpectOutputToContain('source=user_role')
            ->assertExitCode(1);

        $firstClinical->refresh();
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $firstClinical->permission_source);
        $this->app['auth']->forgetGuards();
        $this->actingAs($firstClinical)->getJson('/api/v1/lookups/polyclinics')->assertForbidden();

        // 2. Batch campuran (`--approve-local` valid + `--revoke-review` tidak ditemukan) juga wajib atomik.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['batch.admin.one'],
            '--revoke-review' => ['missing.revoke.target'],
        ])
            ->expectsOutputToContain('missing.revoke.target')
            ->assertExitCode(1);

        $firstAdmin->refresh();
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $firstAdmin->permission_source);
        $this->app['auth']->forgetGuards();
        $this->actingAs($firstAdmin)->getJson('/api/v1/master-data/guarantors')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($firstAdmin)->getJson('/api/v1/lookups/polyclinics')->assertForbidden();

        // 3. Jika seluruh daftar valid, batch berjalan atomik dan membuka akses kedua akun lokal sah.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['batch.clinical.one', 'batch.admin.one'],
            '--fail-on-review' => true,
        ])
            ->expectsOutputToContain('needs_review=0')
            ->assertExitCode(0);

        $firstClinical->refresh();
        $firstAdmin->refresh();
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $firstClinical->permission_source);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $firstAdmin->permission_source);

        $this->app['auth']->forgetGuards();
        $this->actingAs($firstClinical)->getJson('/api/v1/lookups/polyclinics')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($firstAdmin)->getJson('/api/v1/master-data/guarantors')->assertOk();
    }

    public function test_000008_and_000009_recover_prematurely_revoked_local_accounts_from_verifiable_records(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        // Uji upgrade setelah 000008 lama tercatat sehingga 000009 memulihkan akun `simrs_revoked`.
        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $schemaAt000008 = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name <= '2026_12_02_000008_reconcile_misclassified_permission_source_on_users_table',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($schemaAt000008);

        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE tbl_user (id INTEGER PRIMARY KEY AUTOINCREMENT, id_pegawai INTEGER NULL, nama VARCHAR(255) NULL, username VARCHAR(255) NOT NULL, status VARCHAR(5) DEFAULT "1", is_active INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_group (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, deskripsi TEXT NULL, status INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_privileges (id INTEGER PRIMARY KEY AUTOINCREMENT, id_user INTEGER NOT NULL, id_user_group INTEGER NOT NULL, status INTEGER DEFAULT 1, is_default INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE log_user (id INTEGER PRIMARY KEY AUTOINCREMENT, waktu DATETIME NULL, user VARCHAR(100) NULL, role VARCHAR(100) NULL, log TEXT NULL, deleted_at DATETIME NULL, status INTEGER DEFAULT 1)');
        LegacyAccess::clearCache();

        $this->seedUpgradePolyclinic('POLI-REC', 'Poli Pemulihan');

        // Simulasikan seluruh akun ini telanjur dicabut oleh sinkronisasi versi lama (`simrs_revoked`, `permissions=[]`).
        $localAdminVerifiedExport = User::factory()->create([
            'username' => 'local.admin.export.only',
            'email' => 'local.export@app.local',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);
        $localAdminRoleOnlyAudit = User::factory()->create([
            'username' => 'local.admin.revoked',
            'email' => 'local.admin.revoked@app.local',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);
        $localClinicalFromLog = User::factory()->create([
            'username' => 'local.clinical.log',
            'email' => 'local.clinical.log@app.local',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);
        $seededAdminRevoked = User::factory()->create([
            'username' => 'admin',
            'email' => 'admin@example.com',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);
        $deletedSimrsWithLegacyAudit = User::factory()->create([
            'username' => 'dr.deleted.legacy.audit',
            'email' => 'dr.deleted.audit@simrs.local',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);
        $revokedNoEvidence = User::factory()->create([
            'username' => 'dr.revoked.no.evidence',
            'email' => 'dr.revoked.no@simrs.local',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);

        // Catatan audit lokal:
        // - `local.admin.export.only` punya bukti persetujuan CLI eksplisit (`approve_local`, `explicit_grant=true`, `['master-data.export']`)
        // - `local.admin.revoked` hanya punya catatan aktivitas/role lama tanpa daftar izin (`metadata = null`)
        // - `dr.deleted.legacy.audit` punya jejak `legacy_user_id` SIMRS.
        DB::table('master_data_audit_logs')->insert([
            [
                'user_id' => $localAdminVerifiedExport->id,
                'legacy_user_id' => null,
                'username' => 'local.admin.export.only',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'approve_local',
                'method' => 'CLI',
                'path' => 'simrs:map-legacy-permissions',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => json_encode([
                    'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
                    'approved_via' => 'simrs:map-legacy-permissions',
                    'explicit_grant' => true,
                ], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 06:55:00',
            ],
            [
                'user_id' => $localAdminRoleOnlyAudit->id,
                'legacy_user_id' => null,
                'username' => 'local.admin.revoked',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'create',
                'method' => 'POST',
                'path' => 'api/v1/master-data/polyclinics',
                'route_name' => 'polyclinics.store',
                'status_code' => 201,
                'metadata' => null,
                'created_at' => '2026-12-03 07:00:00',
            ],
            [
                'user_id' => $deletedSimrsWithLegacyAudit->id,
                'legacy_user_id' => 505,
                'username' => 'dr.deleted.legacy.audit',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'create',
                'method' => 'POST',
                'path' => 'api/v1/master-data/polyclinics',
                'route_name' => 'polyclinics.store',
                'status_code' => 201,
                'metadata' => null,
                'created_at' => '2026-12-03 07:05:00',
            ],
        ]);
        $legacy->table('log_user')->insert([
            'waktu' => '2026-12-03 07:10:00',
            'user' => 'local.clinical.log',
            'role' => 'Dokter',
            'log' => 'Master Data options [GET api/v1/lookups/polyclinics] (HTTP 200, legacy_user_id: null)',
            'deleted_at' => '0000-00-00 00:00:00',
            'status' => 1,
        ]);

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTrue(
            DB::table('migrations')
                ->where('migration', '2026_12_02_000009_recover_revoked_local_accounts_on_users_table')
                ->exists(),
        );

        $localAdminVerifiedExport->refresh();
        $localAdminRoleOnlyAudit->refresh();
        $localClinicalFromLog->refresh();
        $seededAdminRevoked->refresh();
        $deletedSimrsWithLegacyAudit->refresh();
        $revokedNoEvidence->refresh();

        // 1. Akun ber-role admin dengan snapshot izin terverifikasi hanya memulihkan `['master-data.export']` (TIDAK all-5!)
        //    dan tetap `needs_review` (fail-closed) sampai dikonfirmasi operator.
        $this->assertSame(User::ROLE_ADMIN, $localAdminVerifiedExport->role);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $localAdminVerifiedExport->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $localAdminVerifiedExport->permission_source);

        // 2. Akun dengan catatan lama hanya memuat role (`metadata=null` / `log_user`) memulihkan `role`,
        //    namun MEMPERTAHANKAN `permissions = []` dan status `needs_review` agar operator meninjau daftar izin!
        $this->assertSame(User::ROLE_ADMIN, $localAdminRoleOnlyAudit->role);
        $this->assertSame([], $localAdminRoleOnlyAudit->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $localAdminRoleOnlyAudit->permission_source);

        $this->assertSame('doctor', $localClinicalFromLog->role);
        $this->assertSame([], $localClinicalFromLog->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $localClinicalFromLog->permission_source);

        // Admin bawaan yang kehilangan daftar izinnya tanpa snapshot izin terverifikasi hanya memulihkan role
        // ke status `needs_review` (`permissions = []`) agar operator meninjau ulang cakupan izinnya.
        $this->assertSame(User::ROLE_ADMIN, $seededAdminRevoked->role);
        $this->assertSame([], $seededAdminRevoked->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $seededAdminRevoked->permission_source);

        // Akun dengan jejak `legacy_user_id` SIMRS atau tanpa catatan terverifikasi TIDAK boleh dipulihkan.
        $this->assertSame(User::ROLE_USER, $deletedSimrsWithLegacyAudit->role);
        $this->assertSame([], $deletedSimrsWithLegacyAudit->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $deletedSimrsWithLegacyAudit->permission_source);

        $this->assertSame(User::ROLE_USER, $revokedNoEvidence->role);
        $this->assertSame([], $revokedNoEvidence->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $revokedNoEvidence->permission_source);

        // Sebelum dikonfirmasi, akun `needs_review` (termasuk admin bawaan) tertahan.
        $this->app['auth']->forgetGuards();
        $this->actingAs($localAdminVerifiedExport)->getJson('/api/v1/master-data/guarantors')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($seededAdminRevoked)->getJson('/api/v1/master-data/guarantors')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($seededAdminRevoked)->postJson('/api/v1/master-data/guarantors', ['code' => 'P-ADM', 'name' => 'Blocked'])->assertForbidden();

        // `--approve-local` pada akun tanpa daftar izin terverifikasi (termasuk admin bawaan) WAJIB ditolak!
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.admin.revoked'],
        ])
            ->expectsOutputToContain('hanya memuat role')
            ->assertExitCode(1);

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['admin'],
        ])
            ->expectsOutputToContain('tanpa daftar izin terverifikasi')
            ->assertExitCode(1);

        // Menyetujui `local.admin.export.only` HANYA membuka izin ekspor; tulis/ubah status/baca tetap 403!
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.admin.export.only'],
        ])->assertExitCode(0);

        $localAdminVerifiedExport->refresh();
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $localAdminVerifiedExport->permissions);
        $this->assertFalse($localAdminVerifiedExport->hasPermission(User::PERMISSION_MASTER_DATA_WRITE));
        $this->assertFalse($localAdminVerifiedExport->hasPermission(User::PERMISSION_MASTER_DATA_STATUS));
        $this->assertFalse($localAdminVerifiedExport->hasPermission(User::PERMISSION_MASTER_DATA_READ));
        $this->assertTrue($localAdminVerifiedExport->hasPermission(User::PERMISSION_MASTER_DATA_EXPORT));

        $this->app['auth']->forgetGuards();
        $this->actingAs($localAdminVerifiedExport)->postJson('/api/v1/master-data/guarantors', ['code' => 'P2', 'name' => 'Test'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($localAdminVerifiedExport)->patchJson('/api/v1/master-data/guarantors/1/status', ['is_active' => false])->assertForbidden();

        // Operator meninjau & menetapkan izin eksplisit untuk akun ber-catatan role saja.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.admin.revoked'],
            '--grant-permissions' => ['master-data.export,master-data.read'],
        ])->assertExitCode(0);

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['admin'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
        ])->assertExitCode(0);

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.clinical.log'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
            '--fail-on-review' => true,
        ])
            ->expectsOutputToContain('needs_review=0')
            ->assertExitCode(0);

        $this->app['auth']->forgetGuards();
        $this->actingAs($seededAdminRevoked->fresh())->postJson('/api/v1/master-data/guarantors', ['code' => 'P-ADM-W', 'name' => 'NoWrite'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($seededAdminRevoked->fresh())->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])->assertOk();

        $localAdminRoleOnlyAudit->refresh();
        $this->assertSame(['master-data.export', 'master-data.read'], $localAdminRoleOnlyAudit->permissions);
        $this->app['auth']->forgetGuards();
        $this->actingAs($localAdminRoleOnlyAudit)->getJson('/api/v1/master-data/guarantors')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($localAdminRoleOnlyAudit)->postJson('/api/v1/master-data/guarantors', ['code' => 'P3', 'name' => 'NoWrite'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($localClinicalFromLog->fresh())->getJson('/api/v1/lookups/polyclinics')->assertOk();
    }

    public function test_approve_local_directly_recovers_simrs_revoked_local_account_with_verifiable_audit_and_rejects_unverified(): void
    {
        Schema::dropAllTables();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->seedUpgradePolyclinic('POLI-DIR', 'Poli Direct Recovery');

        // Jalur nyata: admin lokal berizin ekspor saja mencatat audit lewat MasterDataAuditLogger sebelum terhapus izinnya.
        $exportOnlyAdmin = User::factory()->create([
            'username' => 'local.direct.export',
            'role' => User::ROLE_ADMIN,
            'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);
        $legacyAuditRevoked = User::factory()->create([
            'username' => 'dr.simrs.legacy.audit',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);
        $roleOnlyRevoked = User::factory()->create([
            'username' => 'local.role.only.revoked',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);
        $noEvidenceRevoked = User::factory()->create([
            'username' => 'revoked.no.evidence',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);

        // Eksekusi request ekspor nyata (`MasterDataAuditLogger`) mencatat log aktivitas beserta snapshot izin aktual,
        // namun log aktivitas HTTP saja TIDAK boleh dianggap sebagai bukti persetujuan pemberian izin.
        $this->actingAs($exportOnlyAdmin)
            ->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])
            ->assertOk();

        $writtenAudit = DB::table('master_data_audit_logs')->where('user_id', $exportOnlyAdmin->id)->first();
        $this->assertNotNull($writtenAudit);
        $decodedMeta = json_decode((string) $writtenAudit->metadata, true);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $decodedMeta['permissions'] ?? null);

        $verifiedCliExportAdmin = User::factory()->create([
            'username' => 'local.cli.verified.export',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);

        // Simulasikan sinkronisasi versi lama telah mengosongkan akun ekspor tersebut menjadi `simrs_revoked`.
        DB::table('users')->where('id', $exportOnlyAdmin->id)->update([
            'role' => User::ROLE_USER,
            'permissions' => json_encode([], JSON_THROW_ON_ERROR),
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);

        DB::table('master_data_audit_logs')->insert([
            [
                'user_id' => $verifiedCliExportAdmin->id,
                'legacy_user_id' => null,
                'username' => 'local.cli.verified.export',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'approve_local',
                'method' => 'CLI',
                'path' => 'simrs:map-legacy-permissions',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => json_encode([
                    'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
                    'approved_via' => 'simrs:map-legacy-permissions',
                    'explicit_grant' => true,
                ], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 07:18:00',
            ],
            [
                'user_id' => $roleOnlyRevoked->id,
                'legacy_user_id' => null,
                'username' => 'local.role.only.revoked',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'update',
                'method' => 'PUT',
                'path' => 'api/v1/master-data/polyclinics/1',
                'route_name' => 'polyclinics.update',
                'status_code' => 200,
                'metadata' => null,
                'created_at' => '2026-12-03 07:20:00',
            ],
            [
                'user_id' => $legacyAuditRevoked->id,
                'legacy_user_id' => 777,
                'username' => 'dr.simrs.legacy.audit',
                'user_role' => 'doctor',
                'action' => 'create',
                'method' => 'POST',
                'path' => 'api/v1/lookups/generic-medicines',
                'route_name' => 'lookups.generic-medicines.store',
                'status_code' => 201,
                'metadata' => null,
                'created_at' => '2026-12-03 07:25:00',
            ],
        ]);

        // Akun `simrs_revoked` yang punya jejak `legacy_user_id` SIMRS atau tanpa bukti wajib ditolak (termasuk bila diberi --grant-permissions).
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['dr.simrs.legacy.audit'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
        ])
            ->expectsOutputToContain('tidak memiliki catatan terverifikasi untuk pemulihan')
            ->assertExitCode(1);

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['revoked.no.evidence'],
        ])
            ->expectsOutputToContain('tidak memiliki catatan terverifikasi untuk pemulihan')
            ->assertExitCode(1);

        // Akun `simrs_revoked` yang catatan audit lamanya hanya memuat role WAJIB meminta tinjauan izin operator (`--grant-permissions`).
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.role.only.revoked'],
        ])
            ->expectsOutputToContain('hanya memuat role')
            ->assertExitCode(1);

        // Akun `simrs_revoked` yang hanya memiliki log aktivitas HTTP (`GET /export`) tanpa bukti `approve_local`
        // juga wajib meminta tinjauan izin `--grant-permissions`.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.direct.export'],
        ])
            ->expectsOutputToContain('bukti pemberian izin eksplisit')
            ->assertExitCode(1);

        // Akun `simrs_revoked` dengan bukti CLI eksplisit (`approve_local`, `explicit_grant=true`) pulih tepat sesuai izin awalnya (`['master-data.export']`), tanpa eskalasi `write`/`status`.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.cli.verified.export'],
        ])
            ->expectsOutputToContain('Status akhir akun `local.cli.verified.export` pasca `--approve-local`: sync=skipped role=admin source=user_role')
            ->assertExitCode(0);

        $verifiedCliExportAdmin->refresh();
        $this->assertSame(User::ROLE_ADMIN, $verifiedCliExportAdmin->role);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $verifiedCliExportAdmin->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $verifiedCliExportAdmin->permission_source);
        $this->assertFalse($verifiedCliExportAdmin->hasPermission(User::PERMISSION_MASTER_DATA_WRITE));
        $this->assertFalse($verifiedCliExportAdmin->hasPermission(User::PERMISSION_MASTER_DATA_STATUS));
        $this->assertFalse($verifiedCliExportAdmin->hasPermission(User::PERMISSION_MASTER_DATA_READ));

        $this->app['auth']->forgetGuards();
        $this->actingAs($verifiedCliExportAdmin)->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($verifiedCliExportAdmin)->postJson('/api/v1/master-data/guarantors', ['code' => 'ESC', 'name' => 'No Escalation'])->assertForbidden();

        // Setelah operator meninjau izin `local.direct.export` dan `local.role.only.revoked` via `--grant-permissions`, akun disetujui tepat sesuai daftar izin pilihan.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.direct.export'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
        ])->assertExitCode(0);

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.role.only.revoked'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
            '--fail-on-review' => true,
        ])
            ->expectsOutputToContain('needs_review=0')
            ->assertExitCode(0);

        $roleOnlyRevoked->refresh();
        $this->assertSame(User::ROLE_ADMIN, $roleOnlyRevoked->role);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $roleOnlyRevoked->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $roleOnlyRevoked->permission_source);
        $this->assertFalse($roleOnlyRevoked->hasPermission(User::PERMISSION_MASTER_DATA_WRITE));
    }

    public function test_incomplete_simrs_authorization_schema_and_post_sync_mismatch_roll_back_batch_decisions(): void
    {
        Schema::dropAllTables();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->seedUpgradePolyclinic('POLI-TX', 'Poli Transaksi');

        // Skema otorisasi SIMRS tidak lengkap: ketiga tabel ada, tetapi `tbl_user_privileges`
        // kehilangan kolom `is_default` & `deleted_at` sehingga query otorisasi melempar `QueryException`.
        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE tbl_user (id INTEGER PRIMARY KEY AUTOINCREMENT, id_pegawai INTEGER NULL, nama VARCHAR(255) NULL, username VARCHAR(255) NOT NULL, status VARCHAR(5) DEFAULT "1", is_active INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_group (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, deskripsi TEXT NULL, status INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE tbl_user_privileges (id INTEGER PRIMARY KEY AUTOINCREMENT, id_user INTEGER NOT NULL, id_user_group INTEGER NOT NULL, status INTEGER DEFAULT 1)');
        $legacy->table('tbl_user_group')->insert([
            ['id' => 5, 'nama' => 'Dokter', 'deskripsi' => 'Dokter', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user')->insert([
            ['id' => 880, 'username' => 'dr.tx.incomplete', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user_privileges')->insert([
            ['id' => 88, 'id_user' => 880, 'id_user_group' => 5, 'status' => 1],
        ]);
        LegacyAccess::clearCache();

        // Akun klinis yang akan diproses oleh `syncAll` sebelum `dr.tx.incomplete` melempar `QueryException`,
        // untuk memverifikasi rollback mencakup keputusan batch maupun pembaruan `syncAll`.
        $earlierUnmappedLocal = User::factory()->create([
            'username' => 'earlier.local.unmapped',
            'role' => User::ROLE_CLINICAL,
            'permissions' => null,
            'permission_source' => null,
        ]);

        $localReviewClinical = User::factory()->create([
            'username' => 'local.tx.clinical',
            'role' => User::ROLE_CLINICAL,
            'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        $exportOnlyAdmin = User::factory()->create([
            'username' => 'local.tx.export',
            'role' => User::ROLE_ADMIN,
            'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        $simrsDoctor = User::factory()->create([
            'username' => 'dr.tx.incomplete',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'permission_source' => null,
        ]);

        // 1. Persetujuan `--approve-local` diikuti `syncAll()` yang gagal dengan `QueryException`:
        //    seluruh transaksi wajib di-rollback sehingga akun tetap `needs_review` dan ditolak (403) pada lookup.
        $thrown = false;
        try {
            $this->artisan('simrs:map-legacy-permissions', [
                '--approve-local' => ['local.tx.clinical'],
            ]);
        } catch (QueryException) {
            $thrown = true;
        }
        $this->assertTrue($thrown, 'Sinkronisasi pada skema otorisasi SIMRS tidak lengkap harus melempar QueryException.');

        $localReviewClinical->refresh();
        $earlierUnmappedLocal->refresh();
        $simrsDoctor->refresh();

        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $localReviewClinical->permission_source);
        $this->assertNull($earlierUnmappedLocal->permissions);
        $this->assertNull($earlierUnmappedLocal->permission_source);
        $this->assertNull($simrsDoctor->permission_source);

        $this->app['auth']->forgetGuards();
        $this->actingAs($localReviewClinical)->getJson('/api/v1/lookups/polyclinics')->assertForbidden();

        // 2. Lengkapi skema otorisasi SIMRS, lalu uji kegagalan verifikasi akhir (`--approve-local` dengan `--force`
        //    yang melebarkan izin akun ekspor): perubahan harus dibatalkan di dalam transaksi yang sama.
        $legacy->statement('ALTER TABLE tbl_user_privileges ADD COLUMN is_default INTEGER DEFAULT 1');
        $legacy->statement('ALTER TABLE tbl_user_privileges ADD COLUMN deleted_at DATETIME NULL');
        LegacyAccess::clearCache();

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.tx.export'],
            '--force' => true,
        ])
            ->expectsOutputToContain('gagal bertahan pasca-sinkronisasi (perubahan dibatalkan)')
            ->assertExitCode(1);

        $exportOnlyAdmin->refresh();
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $exportOnlyAdmin->permission_source);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $exportOnlyAdmin->permissions);

        $this->app['auth']->forgetGuards();
        $this->actingAs($exportOnlyAdmin)->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])->assertForbidden();

        // 3. Saat skema lengkap & verifikasi akhir konsisten, persetujuan + sync berhasil atomik.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.tx.clinical', 'local.tx.export'],
            '--fail-on-review' => true,
        ])
            ->expectsOutputToContain('needs_review=0')
            ->assertExitCode(0);

        $localReviewClinical->refresh();
        $exportOnlyAdmin->refresh();
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $localReviewClinical->permission_source);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $exportOnlyAdmin->permission_source);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $exportOnlyAdmin->permissions);

        $this->app['auth']->forgetGuards();
        $this->actingAs($localReviewClinical)->getJson('/api/v1/lookups/polyclinics')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($exportOnlyAdmin)->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])->assertOk();
    }

    public function test_upgrade_after_stale_000009_reconciles_unverified_synthesized_permissions_and_blocks_write_without_grant(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        // Simulasikan posisi database setelah menjalankan migrasi hingga 000009 versi lama (`32fce77`),
        // sehingga 000009 sudah tercatat di tabel `migrations`.
        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $schemaAt000009 = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name <= '2026_12_02_000009_recover_revoked_local_accounts_on_users_table',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($schemaAt000009);

        $this->assertTrue(
            DB::table('migrations')
                ->where('migration', '2026_12_02_000009_recover_revoked_local_accounts_on_users_table')
                ->exists(),
        );
        $this->assertFalse(
            DB::table('migrations')
                ->where('migration', '2026_12_03_000010_reconcile_unverified_permissions_on_users_table')
                ->exists(),
        );

        $this->seedUpgradePolyclinic('POLI-S10', 'Poli Upgrade 000010');

        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE log_user (id INTEGER PRIMARY KEY AUTOINCREMENT, waktu DATETIME NULL, user VARCHAR(100) NULL, role VARCHAR(100) NULL, log TEXT NULL, deleted_at DATETIME NULL, status INTEGER DEFAULT 1)');
        LegacyAccess::clearCache();

        // Akun hasil 000009 versi lama (`32fce77`) yang mengisi seluruh izin Master Data dari catatan audit role-only.
        $staleRoleAuditAdmin = User::factory()->create([
            'username' => 'stale.role.audit.admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        $staleBeforeMigrateAdmin = User::factory()->create([
            'username' => 'stale.before.migrate.admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        $staleLogUserClinical = User::factory()->create([
            'username' => 'stale.loguser.clinical',
            'role' => 'doctor',
            'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        // Akun dengan snapshot izin eksport eksplisit yang sempat diperlebar oleh 000009 lama ke seluruh 5 izin.
        $staleExportAdmin = User::factory()->create([
            'username' => 'stale.export.narrow.admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        // Admin lokal sah pra-000006 tanpa catatan audit lama harus tetap mempertahankan izin tersimpannya.
        $preUpgradeLocalAdmin = User::factory()->create([
            'username' => 'preupgrade.local.admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        DB::table('master_data_audit_logs')->insert([
            [
                'user_id' => $staleRoleAuditAdmin->id,
                'legacy_user_id' => null,
                'username' => 'stale.role.audit.admin',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'create',
                'method' => 'POST',
                'path' => 'api/v1/master-data/polyclinics',
                'route_name' => 'polyclinics.store',
                'status_code' => 201,
                'metadata' => null,
                'created_at' => '2026-12-03 07:00:00',
            ],
            [
                'user_id' => $staleBeforeMigrateAdmin->id,
                'legacy_user_id' => null,
                'username' => 'stale.before.migrate.admin',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'update',
                'method' => 'PUT',
                'path' => 'api/v1/master-data/polyclinics/1',
                'route_name' => 'polyclinics.update',
                'status_code' => 200,
                'metadata' => null,
                'created_at' => '2026-12-03 07:05:00',
            ],
            [
                'user_id' => $staleExportAdmin->id,
                'legacy_user_id' => null,
                'username' => 'stale.export.narrow.admin',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'approve_local',
                'method' => 'CLI',
                'path' => 'simrs:map-legacy-permissions',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => json_encode([
                    'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
                    'approved_via' => 'simrs:map-legacy-permissions',
                    'explicit_grant' => true,
                ], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 07:10:00',
            ],
        ]);
        $legacy->table('log_user')->insert([
            'waktu' => '2026-12-03 07:15:00',
            'user' => 'stale.loguser.clinical',
            'role' => 'Dokter',
            'log' => 'Master Data options [GET api/v1/lookups/polyclinics] (HTTP 200, legacy_user_id: null)',
            'deleted_at' => '0000-00-00 00:00:00',
            'status' => 1,
        ]);

        // 1. Bahkan sebelum migrasi 000010 dijalankan, `--approve-local` biasa pada akun dengan riwayat role-only
        //    WAJIB ditolak agar izin sintetis dari 000009 lama tidak membuka akses tulis tanpa verifikasi.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['stale.before.migrate.admin'],
        ])
            ->expectsOutputToContain('hanya memuat role')
            ->assertExitCode(1);

        $staleBeforeMigrateAdmin->refresh();
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $staleBeforeMigrateAdmin->permission_source);
        $this->app['auth']->forgetGuards();
        $this->actingAs($staleBeforeMigrateAdmin)
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-BLOCK', 'name' => 'Blocked'])
            ->assertForbidden();

        // 2. Jalankan `php artisan migrate --force` (menerapkan 000010) untuk merekonsiliasi DB yang sudah mencatat 000009 lama.
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTrue(
            DB::table('migrations')
                ->where('migration', '2026_12_03_000010_reconcile_unverified_permissions_on_users_table')
                ->exists(),
        );

        $staleRoleAuditAdmin->refresh();
        $staleBeforeMigrateAdmin->refresh();
        $staleLogUserClinical->refresh();
        $staleExportAdmin->refresh();
        $preUpgradeLocalAdmin->refresh();

        $this->assertSame([], $staleRoleAuditAdmin->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $staleRoleAuditAdmin->permission_source);
        $this->assertSame([], $staleBeforeMigrateAdmin->permissions);
        $this->assertSame([], $staleLogUserClinical->permissions);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $staleExportAdmin->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $staleExportAdmin->permission_source);
        $this->assertSame(User::MASTER_DATA_PERMISSIONS, $preUpgradeLocalAdmin->permissions);

        // 3. Setelah migrasi 000010, persetujuan biasa tanpa `--grant-permissions` tetap ditolak dan akses tulis diblokir.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['stale.role.audit.admin'],
        ])
            ->expectsOutputToContain('hanya memuat role')
            ->assertExitCode(1);

        $this->app['auth']->forgetGuards();
        $this->actingAs($staleRoleAuditAdmin->fresh())
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-BLOCK2', 'name' => 'Blocked After Migrate'])
            ->assertForbidden();

        // 4. Akun dengan snapshot ekspor terverifikasi pulih ke ekspor saja, sementara akun role-only disetujui eksplisit.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['stale.export.narrow.admin'],
        ])->assertExitCode(0);

        $this->app['auth']->forgetGuards();
        $this->actingAs($staleExportAdmin->fresh())
            ->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($staleExportAdmin->fresh())
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-NO-W', 'name' => 'No Write'])
            ->assertForbidden();

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['stale.role.audit.admin'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_READ],
        ])->assertExitCode(0);

        $this->app['auth']->forgetGuards();
        $this->actingAs($staleRoleAuditAdmin->fresh())->getJson('/api/v1/master-data/guarantors')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($staleRoleAuditAdmin->fresh())
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-NO-W2', 'name' => 'Read Only'])
            ->assertForbidden();

        $this->assertSame(0, app(LegacyUserPermissionMapper::class)->backfillPermissionSources());
    }

    public function test_restricted_built_in_admin_does_not_regain_full_permissions_without_verified_snapshot_or_explicit_grant(): void
    {
        Schema::dropAllTables();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        Config::set('auth.dev_admin_username', 'sysadmin');

        $this->seedUpgradePolyclinic('POLI-ADM', 'Poli Admin Bawaan');

        // 1. Admin bawaan (`admin` + `admin@example.com`) yang semula hanya punya izin ekspor, lalu riwayatnya hanya mencatat role.
        $restrictedBuiltInAdmin = User::factory()->create([
            'username' => 'admin',
            'email' => 'admin@example.com',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);

        // 2. Akun admin lain (`sysadmin`) dengan snapshot izin ekspor eksplisit.
        $verifiedExportBuiltInAdmin = User::factory()->create([
            'username' => 'sysadmin',
            'email' => 'sysadmin@example.com',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);

        DB::table('master_data_audit_logs')->insert([
            [
                'user_id' => $restrictedBuiltInAdmin->id,
                'legacy_user_id' => null,
                'username' => 'admin',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'export',
                'method' => 'GET',
                'path' => 'api/v1/master-data/procedures/export',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => null,
                'created_at' => '2026-12-03 07:00:00',
            ],
            [
                'user_id' => $verifiedExportBuiltInAdmin->id,
                'legacy_user_id' => null,
                'username' => 'sysadmin',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'approve_local',
                'method' => 'CLI',
                'path' => 'simrs:map-legacy-permissions',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => json_encode([
                    'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
                    'approved_via' => 'simrs:map-legacy-permissions',
                    'explicit_grant' => true,
                ], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 07:05:00',
            ],
        ]);

        app(LegacyUserPermissionMapper::class)->backfillPermissionSources();

        $restrictedBuiltInAdmin->refresh();
        $verifiedExportBuiltInAdmin->refresh();

        // Admin bawaan dengan riwayat role-only TIDAK boleh otomatis menerima seluruh izin Master Data maupun `user_role`.
        $this->assertSame(User::ROLE_ADMIN, $restrictedBuiltInAdmin->role);
        $this->assertSame([], $restrictedBuiltInAdmin->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $restrictedBuiltInAdmin->permission_source);

        // Snapshot izin ekspor terverifikasi dipulihkan tepat hanya untuk ekspor saja.
        $this->assertSame(User::ROLE_ADMIN, $verifiedExportBuiltInAdmin->role);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $verifiedExportBuiltInAdmin->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $verifiedExportBuiltInAdmin->permission_source);

        // Persetujuan biasa untuk `admin` wajib ditolak sampai operator menetapkan izin eksplisit.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['admin'],
        ])
            ->expectsOutputToContain('hanya memuat role')
            ->assertExitCode(1);

        $this->app['auth']->forgetGuards();
        $this->actingAs($restrictedBuiltInAdmin->fresh())
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-ADM1', 'name' => 'No Write'])
            ->assertForbidden();

        // Persetujuan dengan izin ekspor eksplisit membuka ekspor saja dan tetap menolak akses tulis/baca.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['admin'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
        ])->assertExitCode(0);

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['sysadmin'],
            '--fail-on-review' => true,
        ])
            ->expectsOutputToContain('needs_review=0')
            ->assertExitCode(0);

        $restrictedBuiltInAdmin->refresh();
        $verifiedExportBuiltInAdmin->refresh();

        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $restrictedBuiltInAdmin->permissions);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $verifiedExportBuiltInAdmin->permissions);

        $this->app['auth']->forgetGuards();
        $this->actingAs($restrictedBuiltInAdmin)
            ->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($restrictedBuiltInAdmin)
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-ADM2', 'name' => 'No Escalation'])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->actingAs($verifiedExportBuiltInAdmin)
            ->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($verifiedExportBuiltInAdmin)
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-SYS1', 'name' => 'No Escalation'])
            ->assertForbidden();

        // 3. Uji juga `dev_admin_username` + `admin@example.com` tanpa riwayat audit sama sekali maupun ber-riwayat `needs_review`:
        //    kombinasi username & email bawaan TIDAK memulihkan `MASTER_DATA_PERMISSIONS` secara otomatis.
        DB::table('users')->where('id', $restrictedBuiltInAdmin->id)->update(['email' => 'admin.done@example.com']);
        $devAdminRevokedNoAudit = User::factory()->create([
            'username' => 'sysadmin.new',
            'email' => 'admin@example.com',
            'role' => User::ROLE_USER,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
        ]);
        Config::set('auth.dev_admin_username', 'sysadmin.new');

        app(LegacyUserPermissionMapper::class)->backfillPermissionSources();

        $devAdminRevokedNoAudit->refresh();
        $this->assertSame(User::ROLE_ADMIN, $devAdminRevokedNoAudit->role);
        $this->assertSame([], $devAdminRevokedNoAudit->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $devAdminRevokedNoAudit->permission_source);

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['sysadmin.new'],
        ])
            ->expectsOutputToContain('tanpa daftar izin terverifikasi')
            ->assertExitCode(1);

        $this->app['auth']->forgetGuards();
        $this->actingAs($devAdminRevokedNoAudit->fresh())
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-SYS2', 'name' => 'Blocked'])
            ->assertForbidden();
    }

    public function test_upgrade_from_203a572_reconciles_auto_recovered_user_role_accounts_while_preserving_valid_approval_proofs(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        // Simulasikan database yang sudah menjalankan migrasi hingga 000010 (posisi pasca-203a572 + 000010),
        // sehingga hanya migrasi 000011 yang tertunda.
        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $schemaAt000010 = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name <= '2026_12_03_000010_reconcile_unverified_permissions_on_users_table',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($schemaAt000010);

        $this->assertFalse(
            DB::table('migrations')
                ->where('migration', '2026_12_03_000011_reconcile_legacy_user_role_accounts_on_users_table')
                ->exists(),
        );

        $this->seedUpgradePolyclinic('POLI-U11', 'Poli Rekonsiliasi 000011');

        // 1. Admin bawaan yang terlanjur dipulihkan mapper `203a572` ke `user_role` + izin penuh
        //    berdasarkan riwayat role-only (`metadata = null`) tanpa persetujuan CLI.
        $legacyRecoveredBuiltInAdmin = User::factory()->create([
            'username' => 'admin',
            'email' => 'admin@example.com',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);

        // 2. Admin yang terlanjur berstatus `user_role` penuh padahal snapshot auditnya hanya memverifikasi ekspor.
        $overPrivilegedUserRoleAdmin = User::factory()->create([
            'username' => 'overpriv.user.role',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);

        // 3. Admin yang sah disetujui via `--approve-local` (punya bukti persetujuan CLI walau dulu ada audit role-only).
        $approvedViaCliAdmin = User::factory()->create([
            'username' => 'approved.cli.admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        // 4. Akun yang hanya mencatat log aktivitas (`verified.full.admin`, `action='create'`) tanpa bukti `approve_local`
        //    WAJIB ikut diturunkan ke `needs_review` tanpa izin; bukan dianggap bukti pemberian izin.
        $activityLogOnlyUserRoleAdmin = User::factory()->create([
            'username' => 'activity.only.full.admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);

        // 5. Dev admin seeder tanpa riwayat audit role-only harus tetap dipertahankan `user_role`.
        Config::set('auth.dev_admin_username', 'dev.seeder');
        $cleanSeederAdmin = User::factory()->create([
            'username' => 'dev.seeder',
            'email' => 'dev.seeder@local.test',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);

        DB::table('master_data_audit_logs')->insert([
            [
                'user_id' => $legacyRecoveredBuiltInAdmin->id,
                'legacy_user_id' => null,
                'username' => 'admin',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'export',
                'method' => 'GET',
                'path' => 'api/v1/master-data/procedures/export',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => null,
                'created_at' => '2026-12-03 07:00:00',
            ],
            [
                'user_id' => $overPrivilegedUserRoleAdmin->id,
                'legacy_user_id' => null,
                'username' => 'overpriv.user.role',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'approve_local',
                'method' => 'CLI',
                'path' => 'simrs:map-legacy-permissions',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => json_encode([
                    'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
                    'approved_via' => 'simrs:map-legacy-permissions',
                    'explicit_grant' => true,
                ], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 07:05:00',
            ],
            [
                'user_id' => $approvedViaCliAdmin->id,
                'legacy_user_id' => null,
                'username' => 'approved.cli.admin',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'create',
                'method' => 'POST',
                'path' => 'api/v1/master-data/polyclinics',
                'route_name' => 'polyclinics.store',
                'status_code' => 201,
                'metadata' => null,
                'created_at' => '2026-12-03 07:10:00',
            ],
            [
                'user_id' => $activityLogOnlyUserRoleAdmin->id,
                'legacy_user_id' => null,
                'username' => 'activity.only.full.admin',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'create',
                'method' => 'POST',
                'path' => 'api/v1/master-data/polyclinics',
                'route_name' => 'polyclinics.store',
                'status_code' => 201,
                'metadata' => json_encode(['permissions' => User::MASTER_DATA_PERMISSIONS], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 07:15:00',
            ],
        ]);

        // Persetujuan CLI yang sah pada `approved.cli.admin` menyimpan bukti `approve_local`.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['approved.cli.admin'],
            '--grant-permissions' => User::MASTER_DATA_PERMISSIONS,
        ])->assertExitCode(0);

        $this->assertDatabaseHas('master_data_audit_logs', [
            'user_id' => $approvedViaCliAdmin->id,
            'action' => 'approve_local',
            'status_code' => 200,
        ]);

        // Jalankan `php artisan migrate --force` -> menerapkan 000011 yang menyapu akun `user_role`.
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTrue(
            DB::table('migrations')
                ->where('migration', '2026_12_03_000011_reconcile_legacy_user_role_accounts_on_users_table')
                ->exists(),
        );

        $legacyRecoveredBuiltInAdmin->refresh();
        $overPrivilegedUserRoleAdmin->refresh();
        $approvedViaCliAdmin->refresh();
        $activityLogOnlyUserRoleAdmin->refresh();
        $cleanSeederAdmin->refresh();

        // Admin bawaan ber-riwayat role-only, akun berizin berlebih, & akun yang hanya bermodal log aktivitas diturunkan ke `needs_review`.
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $legacyRecoveredBuiltInAdmin->permission_source);
        $this->assertSame([], $legacyRecoveredBuiltInAdmin->permissions);

        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $overPrivilegedUserRoleAdmin->permission_source);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $overPrivilegedUserRoleAdmin->permissions);

        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $activityLogOnlyUserRoleAdmin->permission_source);
        $this->assertSame([], $activityLogOnlyUserRoleAdmin->permissions);

        // Akses tulis untuk akun yang diturunkan wajib tertolak (`403`).
        $this->app['auth']->forgetGuards();
        $this->actingAs($legacyRecoveredBuiltInAdmin)
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-REV11', 'name' => 'Blocked Write'])
            ->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($overPrivilegedUserRoleAdmin)
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-OVER11', 'name' => 'Blocked Write'])
            ->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($activityLogOnlyUserRoleAdmin)
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-ACT11', 'name' => 'Blocked Activity Only'])
            ->assertForbidden();

        // Akun dengan bukti persetujuan CLI eksplisit dan seeder bersih TETAP aktif!
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $approvedViaCliAdmin->permission_source);
        $this->assertEqualsCanonicalizing(User::MASTER_DATA_PERMISSIONS, $approvedViaCliAdmin->permissions ?? []);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $cleanSeederAdmin->permission_source);

        $this->app['auth']->forgetGuards();
        $this->actingAs($approvedViaCliAdmin)
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-CLI11', 'name' => 'Allowed CLI', 'service_type' => 'rawat-jalan'])
            ->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->actingAs($cleanSeederAdmin)
            ->getJson('/api/v1/master-data/guarantors')
            ->assertOk();

        // Persetujuan biasa untuk `admin` tetap ditolak tanpa `--grant-permissions`.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['admin'],
        ])
            ->expectsOutputToContain('hanya memuat role')
            ->assertExitCode(1);

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['admin'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
        ])->assertExitCode(0);

        $this->app['auth']->forgetGuards();
        $this->actingAs($legacyRecoveredBuiltInAdmin->fresh())
            ->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($legacyRecoveredBuiltInAdmin->fresh())
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-NOESC', 'name' => 'Still Blocked'])
            ->assertForbidden();

        $this->assertSame(0, app(LegacyUserPermissionMapper::class)->backfillPermissionSources());
    }

    public function test_old_wider_audit_snapshot_does_not_overwrite_narrowed_needs_review_permissions_without_explicit_confirmation(): void
    {
        Schema::dropAllTables();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->seedUpgradePolyclinic('POLI-NRW', 'Poli Narrowed');

        // Akun `needs_review` saat ini hanya menyimpan izin ekspor,
        // sedangkan catatan audit lamanya masih merekam seluruh 5 izin Master Data.
        $narrowedAdmin = User::factory()->create([
            'username' => 'narrowed.export.admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        $anotherNarrowedAdmin = User::factory()->create([
            'username' => 'narrowed.confirm.write',
            'role' => User::ROLE_ADMIN,
            'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        DB::table('master_data_audit_logs')->insert([
            [
                'user_id' => $narrowedAdmin->id,
                'legacy_user_id' => null,
                'username' => 'narrowed.export.admin',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'approve_local',
                'method' => 'CLI',
                'path' => 'simrs:map-legacy-permissions',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => json_encode([
                    'permissions' => User::MASTER_DATA_PERMISSIONS,
                    'approved_via' => 'simrs:map-legacy-permissions',
                    'explicit_grant' => true,
                ], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-02 09:00:00',
            ],
            [
                'user_id' => $anotherNarrowedAdmin->id,
                'legacy_user_id' => null,
                'username' => 'narrowed.confirm.write',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'approve_local',
                'method' => 'CLI',
                'path' => 'simrs:map-legacy-permissions',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => json_encode([
                    'permissions' => User::MASTER_DATA_PERMISSIONS,
                    'approved_via' => 'simrs:map-legacy-permissions',
                    'explicit_grant' => true,
                ], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-02 09:05:00',
            ],
        ]);

        // 1. Rekonsiliasi / migrasi TIDAK boleh menimpa daftar tersimpan (`['master-data.export']`) dengan snapshot penuh yang lebih luas.
        $this->assertSame(0, app(LegacyUserPermissionMapper::class)->backfillPermissionSources());

        $narrowedAdmin->refresh();
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $narrowedAdmin->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $narrowedAdmin->permission_source);

        // 2. Persetujuan biasa `--approve-local` tanpa konfirmasi izin tambahan WAJIB ditolak (exit 1).
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['narrowed.export.admin'],
        ])
            ->expectsOutputToContain('izin tambahan di luar daftar izin tersimpan')
            ->assertExitCode(1);

        $narrowedAdmin->refresh();
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $narrowedAdmin->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $narrowedAdmin->permission_source);

        $this->app['auth']->forgetGuards();
        $this->actingAs($narrowedAdmin)
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-NRW-BLK', 'name' => 'Blocked Write'])
            ->assertForbidden();

        // 3. Operator menyetujui hanya ekspor dengan `--grant-permissions=master-data.export`: tulis tetap ditolak (`403`).
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['narrowed.export.admin'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
        ])->assertExitCode(0);

        $this->app['auth']->forgetGuards();
        $this->actingAs($narrowedAdmin->fresh())
            ->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($narrowedAdmin->fresh())
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-NRW-NOW', 'name' => 'Still No Write'])
            ->assertForbidden();

        // 4. Jika operator sengaja mengonfirmasi tambahan izin via `--grant-permissions`, baru akses tulis dibuka.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['narrowed.confirm.write'],
            '--grant-permissions' => ['master-data.export,master-data.write'],
            '--fail-on-review' => true,
        ])
            ->expectsOutputToContain('needs_review=0')
            ->assertExitCode(0);

        $this->app['auth']->forgetGuards();
        $this->actingAs($anotherNarrowedAdmin->fresh())
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-NRW-OK', 'name' => 'Explicit Write', 'service_type' => 'rawat-jalan'])
            ->assertCreated();
    }

    public function test_upgrade_from_4b9470c_and_stale_000010_blocks_activity_log_proof_overwritten_lists_and_user_role_write_reapproval(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        // Simulasikan database yang sudah menjalankan migrasi lama hingga 000011 (posisi 4b9470c / pasca-000010 lama),
        // sehingga hanya 000012 yang masih tertunda.
        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $schemaAt4b9470c = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name <= '2026_12_03_000011_reconcile_legacy_user_role_accounts_on_users_table',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($schemaAt4b9470c);

        $this->assertFalse(
            DB::table('migrations')
                ->where('migration', '2026_12_03_000012_reconcile_activity_log_and_overwritten_permissions_on_users_table')
                ->exists(),
        );

        $this->seedUpgradePolyclinic('POLI-4B9', 'Poli Upgrade 4b9470c');

        // 1. Akun `user_role` penuh yang dipertahankan 4b9470c hanya berbekal log aktivitas HTTP (`create`).
        $activityLogOnlyUserRole = User::factory()->create([
            'username' => 'upgrade.activity.userrole',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);

        // 2. Akun `needs_review` yang daftar izinnya telanjur ditimpa oleh 000010 lama menjadi 5 izin penuh (dari log aktivitas).
        $overwritten000010ByActivity = User::factory()->create([
            'username' => 'overwritten.000010.activity',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        // 3. Akun `needs_review` yang sebelumnya punya grant eksplisit `[export]`, lalu telanjur ditimpa 000010 ke 5 izin penuh.
        $overwritten000010WithExplicitGrant = User::factory()->create([
            'username' => 'overwritten.000010.explicit',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        // 4. Akun yang sempat disetujui 4b9470c (`explicit_grant=false`) pasca-timpaan 000010 / log aktivitas.
        $unconfirmed4b9470cApproval = User::factory()->create([
            'username' => 'unconfirmed.4b9470c.admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);

        // 5. Akun `user_role` berizin sempit (`[export]`) dengan riwayat snapshot `approve_local` lama lebih luas:
        //    persetujuan ulang tanpa `--grant-permissions` WAJIB ditolak agar tidak membuka izin tulis.
        $narrowedUserRole = User::factory()->create([
            'username' => 'narrowed.reapprove.userrole',
            'role' => User::ROLE_ADMIN,
            'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);

        // 6. Akun `user_role` dengan bukti CLI eksplisit sah (`explicit_grant=true`) wajib tetap aktif.
        $validExplicitUserRole = User::factory()->create([
            'username' => 'valid.explicit.userrole',
            'role' => User::ROLE_ADMIN,
            'permissions' => User::MASTER_DATA_PERMISSIONS,
            'permission_source' => LegacyUserPermissionMapper::SOURCE_USER_ROLE,
        ]);

        DB::table('master_data_audit_logs')->insert([
            [
                'user_id' => $activityLogOnlyUserRole->id,
                'legacy_user_id' => null,
                'username' => 'upgrade.activity.userrole',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'create',
                'method' => 'POST',
                'path' => 'api/v1/master-data/polyclinics',
                'route_name' => 'polyclinics.store',
                'status_code' => 201,
                'metadata' => json_encode(['permissions' => User::MASTER_DATA_PERMISSIONS], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 08:00:00',
            ],
            [
                'user_id' => $overwritten000010ByActivity->id,
                'legacy_user_id' => null,
                'username' => 'overwritten.000010.activity',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'create',
                'method' => 'POST',
                'path' => 'api/v1/master-data/polyclinics',
                'route_name' => 'polyclinics.store',
                'status_code' => 201,
                'metadata' => json_encode(['permissions' => User::MASTER_DATA_PERMISSIONS], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 08:05:00',
            ],
            [
                'user_id' => $overwritten000010WithExplicitGrant->id,
                'legacy_user_id' => null,
                'username' => 'overwritten.000010.explicit',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'approve_local',
                'method' => 'CLI',
                'path' => 'simrs:map-legacy-permissions',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => json_encode([
                    'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
                    'approved_via' => 'simrs:map-legacy-permissions',
                    'explicit_grant' => true,
                ], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 08:10:00',
            ],
            [
                'user_id' => $unconfirmed4b9470cApproval->id,
                'legacy_user_id' => null,
                'username' => 'unconfirmed.4b9470c.admin',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'create',
                'method' => 'POST',
                'path' => 'api/v1/master-data/polyclinics',
                'route_name' => 'polyclinics.store',
                'status_code' => 201,
                'metadata' => json_encode(['permissions' => User::MASTER_DATA_PERMISSIONS], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 08:12:00',
            ],
            [
                'user_id' => $unconfirmed4b9470cApproval->id,
                'legacy_user_id' => null,
                'username' => 'unconfirmed.4b9470c.admin',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'approve_local',
                'method' => 'CLI',
                'path' => 'simrs:map-legacy-permissions',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => json_encode([
                    'permissions' => User::MASTER_DATA_PERMISSIONS,
                    'approved_via' => 'simrs:map-legacy-permissions',
                    'explicit_grant' => false,
                ], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 08:13:00',
            ],
            [
                'user_id' => $narrowedUserRole->id,
                'legacy_user_id' => null,
                'username' => 'narrowed.reapprove.userrole',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'approve_local',
                'method' => 'CLI',
                'path' => 'simrs:map-legacy-permissions',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => json_encode([
                    'permissions' => User::MASTER_DATA_PERMISSIONS,
                    'approved_via' => 'simrs:map-legacy-permissions',
                    'explicit_grant' => true,
                ], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 08:15:00',
            ],
            [
                'user_id' => $validExplicitUserRole->id,
                'legacy_user_id' => null,
                'username' => 'valid.explicit.userrole',
                'user_role' => User::ROLE_ADMIN,
                'action' => 'approve_local',
                'method' => 'CLI',
                'path' => 'simrs:map-legacy-permissions',
                'route_name' => null,
                'status_code' => 200,
                'metadata' => json_encode([
                    'permissions' => User::MASTER_DATA_PERMISSIONS,
                    'approved_via' => 'simrs:map-legacy-permissions',
                    'explicit_grant' => true,
                ], JSON_THROW_ON_ERROR),
                'created_at' => '2026-12-03 08:20:00',
            ],
        ]);

        // Bahkan sebelum 000012 dijalankan, persetujuan biasa tanpa `--grant-permissions` WAJIB menolak ketiga skenario celah.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['overwritten.000010.activity'],
        ])
            ->expectsOutputToContain('bukti pemberian izin eksplisit')
            ->assertExitCode(1);

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['overwritten.000010.explicit'],
        ])
            ->expectsOutputToContain('memuat izin di luar bukti persetujuan eksplisit')
            ->assertExitCode(1);

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['narrowed.reapprove.userrole'],
        ])
            ->expectsOutputToContain('akun sudah berstatus `user_role`; persetujuan ulang memerlukan daftar izin eksplisit')
            ->assertExitCode(1);

        $this->app['auth']->forgetGuards();
        $this->actingAs($narrowedUserRole->fresh())
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-UR-BLK', 'name' => 'Still Blocked'])
            ->assertForbidden();

        // Jalankan `php artisan migrate --force` -> menerapkan migrasi 000012 pada database pasca-000010/000011.
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTrue(
            DB::table('migrations')
                ->where('migration', '2026_12_03_000012_reconcile_activity_log_and_overwritten_permissions_on_users_table')
                ->exists(),
        );

        $activityLogOnlyUserRole->refresh();
        $overwritten000010ByActivity->refresh();
        $overwritten000010WithExplicitGrant->refresh();
        $unconfirmed4b9470cApproval->refresh();
        $validExplicitUserRole->refresh();

        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $activityLogOnlyUserRole->permission_source);
        $this->assertSame([], $activityLogOnlyUserRole->permissions);

        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $unconfirmed4b9470cApproval->permission_source);
        $this->assertSame([], $unconfirmed4b9470cApproval->permissions);

        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $overwritten000010ByActivity->permission_source);
        $this->assertSame([], $overwritten000010ByActivity->permissions);

        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $overwritten000010WithExplicitGrant->permission_source);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $overwritten000010WithExplicitGrant->permissions);

        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $validExplicitUserRole->permission_source);
        $this->assertEqualsCanonicalizing(User::MASTER_DATA_PERMISSIONS, $validExplicitUserRole->permissions ?? []);

        // Akun bermodal log aktivitas / persetujuan tak terkonfirmasi tetap ditolak pada endpoint tulis (`403`).
        $this->app['auth']->forgetGuards();
        $this->actingAs($activityLogOnlyUserRole)->postJson('/api/v1/master-data/guarantors', ['code' => 'P-A1', 'name' => 'No'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($unconfirmed4b9470cApproval)->postJson('/api/v1/master-data/guarantors', ['code' => 'P-A2', 'name' => 'No'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($validExplicitUserRole)->postJson('/api/v1/master-data/guarantors', ['code' => 'P-VAL12', 'name' => 'Allowed Explicit', 'service_type' => 'rawat-jalan'])->assertCreated();

        // Konfirmasi eksplisit `--grant-permissions` wajib digunakan untuk membuka atau memperluas izin.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['overwritten.000010.activity'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
        ])->assertExitCode(0);

        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['narrowed.reapprove.userrole'],
            '--grant-permissions' => ['master-data.export,master-data.write'],
        ])->assertExitCode(0);

        $this->app['auth']->forgetGuards();
        $this->actingAs($overwritten000010ByActivity->fresh())
            ->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])
            ->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($overwritten000010ByActivity->fresh())
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-OVR-NOW', 'name' => 'Export Only'])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->actingAs($narrowedUserRole->fresh())
            ->postJson('/api/v1/master-data/guarantors', ['code' => 'P-UR-OK', 'name' => 'Explicit Expansion', 'service_type' => 'rawat-jalan'])
            ->assertCreated();

        $this->assertSame(0, app(LegacyUserPermissionMapper::class)->backfillPermissionSources());
    }

    public function test_pending_000002_audit_migration_blocks_unlogged_approve_local_until_migrated_then_recovers_cleanly(): void
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        Schema::dropAllTables();
        $repository->createRepository();

        // Simulasikan database lokal di mana migrasi `000002` (`master_data_audit_logs`) & `000006+` tertunda,
        // lalu jalankan `000001` & migrasi sebelum `000002`, atau jalankan selain `000002` dan `000012`.
        $allFiles = $migrator->getMigrationFiles([database_path('migrations')]);
        $without000002 = array_filter(
            $allFiles,
            static fn (string $path, string $name): bool => $name !== '2026_12_02_000002_create_master_data_audit_logs_table'
                && $name < '2026_12_03_000012_reconcile_activity_log_and_overwritten_permissions_on_users_table',
            ARRAY_FILTER_USE_BOTH,
        );
        $migrator->runPending($without000002);

        $this->assertFalse(Schema::hasTable('master_data_audit_logs'));

        $pendingAuditReviewUser = User::factory()->create([
            'username' => 'pending.audit.admin',
            'role' => User::ROLE_ADMIN,
            'permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        // Saat `000002` masih tertunda, `--approve-local` (non-dry-run) wajib menolak karena jejak persetujuan tidak bisa ditulis.
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['pending.audit.admin'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
        ])
            ->expectsOutputToContain('master_data_audit_logs` belum tersedia')
            ->assertExitCode(1);

        $this->assertSame(LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW, $pendingAuditReviewUser->fresh()->permission_source);

        // Terapkan `php artisan migrate --force` -> menjalankan `000002` (tabel audit) dan `000012`.
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTrue(Schema::hasTable('master_data_audit_logs'));
        $this->assertTrue(
            DB::table('migrations')
                ->where('migration', '2026_12_02_000002_create_master_data_audit_logs_table')
                ->exists(),
        );

        // Setelah `000002` terpasang, persetujuan eksplisit berhasil dan menulis bukti `approve_local` (`explicit_grant=true`).
        $this->artisan('simrs:map-legacy-permissions', [
            '--approve-local' => ['pending.audit.admin'],
            '--grant-permissions' => [User::PERMISSION_MASTER_DATA_EXPORT],
        ])->assertExitCode(0);

        $auditRow = DB::table('master_data_audit_logs')
            ->where('user_id', $pendingAuditReviewUser->id)
            ->where('action', 'approve_local')
            ->first();
        $this->assertNotNull($auditRow);
        $decodedMeta = json_decode((string) $auditRow->metadata, true);
        $this->assertTrue($decodedMeta['explicit_grant'] ?? false);
        $this->assertSame([User::PERMISSION_MASTER_DATA_EXPORT], $decodedMeta['permissions'] ?? null);

        // Verifikasi idempotensi `000002` apabila dijalankan saat tabel `master_data_audit_logs` sudah ada.
        $migration000002 = require database_path('migrations/2026_12_02_000002_create_master_data_audit_logs_table.php');
        $migration000002->up();
        $this->assertTrue(Schema::hasTable('master_data_audit_logs'));
    }

    private function seedUpgradePolyclinic(string $code, string $name): void
    {
        if (Schema::hasTable('ref_poliklinik')) {
            Polyclinic::create([
                'code' => $code,
                'name' => $name,
                'service_type' => 'rawat-jalan',
                'is_active' => true,
            ]);

            return;
        }

        DB::table('polyclinics')->insert([
            'code' => $code,
            'name' => $name,
            'service_type' => 'rawat-jalan',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
