<?php

namespace Tests\Feature\Api\V1;

use App\Models\Polyclinic;
use App\Models\User;
use App\Support\LegacyAccess;
use App\Support\LegacyUserPermissionMapper;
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
        Polyclinic::create([
            'code' => 'POLI-UPG',
            'name' => 'Poli Uji Upgrade',
            'service_type' => 'rawat-jalan',
            'is_active' => true,
        ]);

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
        $this->getJson('/api/v1/master-data/polyclinics', [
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
        $this->getJson('/api/v1/master-data/polyclinics', [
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
            ->getJson('/api/v1/master-data/polyclinics')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs(User::query()->findOrFail($fixtures['local_reader_id']))
            ->getJson('/api/v1/master-data/polyclinics')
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

        Polyclinic::create([
            'code' => 'POLI-NRV',
            'name' => 'Poli Review',
            'service_type' => 'rawat-jalan',
            'is_active' => true,
        ]);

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
        $this->actingAs($wildcardReviewUser)->getJson('/api/v1/master-data/polyclinics')->assertForbidden();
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
        $this->getJson('/api/v1/master-data/polyclinics', [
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
        $this->getJson('/api/v1/master-data/polyclinics', [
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
}
