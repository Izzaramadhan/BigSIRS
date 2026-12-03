<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Building;
use App\Models\Employee;
use App\Models\MasterData\Doctor;
use App\Models\MasterData\Icd9Cm;
use App\Models\MasterData\MedicalProcedure;
use App\Models\MasterData\Specialization;
use App\Models\MasterDataAuditLog;
use App\Models\Polyclinic;
use App\Models\ProcedureCategory;
use App\Models\Province;
use App\Models\RoomClass;
use App\Models\User;
use App\Support\DeletedMarker;
use App\Support\LegacyAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MasterDataAccessAndAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        DB::purge('legacy');
        LegacyAccess::clearCache();
        parent::tearDown();
    }

    public function test_guest_is_rejected_with_401_across_all_master_data_and_lookup_scopes(): void
    {
        $this->getJson('/api/v1/master-data/buildings')->assertUnauthorized();
        $this->getJson('/api/v1/master-data/procedures')->assertUnauthorized();
        $this->postJson('/api/v1/master-data/buildings', ['name' => 'Gedung Tamu'])->assertUnauthorized();
        $this->putJson('/api/v1/master-data/buildings/1', ['name' => 'Gedung Tamu'])->assertUnauthorized();
        $this->deleteJson('/api/v1/master-data/buildings/1')->assertUnauthorized();
        $this->postJson('/api/v1/lookups/generic-medicines', ['name' => 'Generik Tamu'])->assertUnauthorized();

        $this->getJson('/api/v1/master-data/room-classes/options')->assertUnauthorized();
        $this->getJson('/api/v1/master-data/polyclinics/service-types')->assertUnauthorized();
        $this->getJson('/api/v1/master-data/activity-types/lookup')->assertUnauthorized();
        $this->getJson('/api/v1/lookups/doctors')->assertUnauthorized();
        $this->getJson('/api/v1/lookups/icd9-cms')->assertUnauthorized();
        $this->getJson('/api/v1/lookups/icd10')->assertUnauthorized();
        $this->getJson('/api/v1/lookups/provinces')->assertUnauthorized();

        $this->patchJson('/api/v1/master-data/polyclinics/1/status', ['is_active' => false])->assertUnauthorized();
        $this->patchJson('/api/v1/master-data/doctors/1/status', ['is_active' => false])->assertUnauthorized();
        $this->patchJson('/api/v1/master-data/procedures/1/visibility', ['is_visible' => false])->assertUnauthorized();
        $this->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])->assertUnauthorized();

        $this->assertSame(0, MasterDataAuditLog::count());
    }

    public function test_unprivileged_authenticated_user_receives_403_across_all_master_data_and_lookup_scopes(): void
    {
        $fixtures = $this->seedInternalFixtures();
        $plainUser = User::factory()->create();

        Sanctum::actingAs($plainUser);

        $this->getJson('/api/v1/master-data/buildings')->assertForbidden();
        $this->getJson('/api/v1/master-data/buildings/'.$fixtures['building']->id)->assertForbidden();
        $this->getJson('/api/v1/master-data/procedures')->assertForbidden();

        $this->postJson('/api/v1/master-data/buildings', ['name' => 'Gedung Tanpa Izin'])->assertForbidden();
        $this->putJson('/api/v1/master-data/buildings/'.$fixtures['building']->id, ['name' => 'Ubah Tanpa Izin'])->assertForbidden();
        $this->deleteJson('/api/v1/master-data/buildings/'.$fixtures['building']->id)->assertForbidden();
        $this->postJson('/api/v1/lookups/generic-medicines', ['name' => 'Generik Tanpa Izin'])->assertForbidden();

        $this->getJson('/api/v1/master-data/room-classes/options')->assertForbidden();
        $this->getJson('/api/v1/master-data/polyclinics/service-types')->assertForbidden();
        $this->getJson('/api/v1/master-data/activity-types/lookup')->assertForbidden();
        $this->getJson('/api/v1/lookups/doctors')->assertForbidden();
        $this->getJson('/api/v1/lookups/icd9-cms')->assertForbidden();
        $this->getJson('/api/v1/lookups/icd9-cms/'.$fixtures['icd9']->id)->assertForbidden();
        $this->getJson('/api/v1/lookups/icd10')->assertForbidden();
        $this->getJson('/api/v1/lookups/provinces')->assertForbidden();

        $this->patchJson('/api/v1/master-data/polyclinics/'.$fixtures['polyclinic']->id.'/status', ['is_active' => false])->assertForbidden();
        $this->patchJson('/api/v1/master-data/doctors/'.$fixtures['doctor']->id.'/status', ['is_active' => false])->assertForbidden();
        $this->patchJson('/api/v1/master-data/procedures/'.$fixtures['procedure']->id.'/visibility', ['is_visible' => false])->assertForbidden();
        $this->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])->assertForbidden();

        $this->assertDatabaseHas('ref_gedung', [
            'id' => $fixtures['building']->id,
            'nama' => 'Gedung Awal',
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);
        $this->assertDatabaseHas('medical_procedures', ['id' => $fixtures['procedure']->id, 'is_visible' => true]);
        $this->assertSame(0, MasterDataAuditLog::count());
    }

    public function test_granular_permissions_enforce_isolation_and_allow_authorized_paths(): void
    {
        $fixtures = $this->seedInternalFixtures();

        // 1. Baca saja (master-data.read + menu gedung untuk modul bangunan)
        $reader = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_READ,
            User::MENU_MASTER_DATA_BUILDINGS,
        ])->create();
        Sanctum::actingAs($reader);

        $this->getJson('/api/v1/master-data/buildings')->assertOk();
        $this->getJson('/api/v1/master-data/buildings/'.$fixtures['building']->id)->assertOk();
        $this->getJson('/api/v1/master-data/procedures')->assertOk();

        $this->getJson('/api/v1/master-data/rooms')->assertForbidden();
        $this->postJson('/api/v1/master-data/buildings', ['name' => 'Gedung Reader'])->assertForbidden();
        $this->getJson('/api/v1/master-data/room-classes/options')->assertForbidden();
        $this->getJson('/api/v1/lookups/provinces')->assertForbidden();
        $this->patchJson('/api/v1/master-data/procedures/'.$fixtures['procedure']->id.'/visibility', ['is_visible' => false])->assertForbidden();
        $this->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])->assertForbidden();

        // 2. Opsi saja (master-data.options & preset peran klinis): akses /lookups/* tetap terbuka,
        //    sedangkan /master-data/*/options membutuhkan izin menu fasilitas terkait.
        foreach ([
            User::factory()->withPermissions([User::PERMISSION_MASTER_DATA_OPTIONS])->create(),
            User::factory()->clinical()->create(),
        ] as $optionsUser) {
            Sanctum::actingAs($optionsUser);

            $this->getJson('/api/v1/master-data/room-classes/options')->assertForbidden();
            $this->getJson('/api/v1/master-data/polyclinics/service-types')->assertForbidden();
            $this->getJson('/api/v1/master-data/polyclinics')->assertForbidden();
            $this->getJson('/api/v1/master-data/employees')->assertForbidden();
            $this->getJson('/api/v1/master-data/doctors')->assertForbidden();
            $this->getJson('/api/v1/master-data/doctor-schedules')->assertForbidden();
            $this->getJson('/api/v1/master-data/activity-types/lookup')->assertOk();
            $this->getJson('/api/v1/lookups/doctors')->assertOk();
            $this->getJson('/api/v1/lookups/rooms')->assertOk();
            $this->getJson('/api/v1/lookups/room-classes')->assertOk();
            $this->getJson('/api/v1/lookups/beds')->assertOk();
            $this->getJson('/api/v1/lookups/provinces')->assertOk();
            $this->getJson('/api/v1/lookups/icd9-cms')->assertOk();
            $this->getJson('/api/v1/lookups/icd9-cms/'.$fixtures['icd9']->id)->assertOk();
            $this->getJson('/api/v1/lookups/icd10')->assertOk();

            $this->getJson('/api/v1/master-data/buildings')->assertForbidden();
            $this->postJson('/api/v1/master-data/buildings', ['name' => 'Gedung Opsi'])->assertForbidden();
            $this->postJson('/api/v1/lookups/generic-medicines', ['name' => 'Generik Opsi'])->assertForbidden();
            $this->patchJson('/api/v1/master-data/procedures/'.$fixtures['procedure']->id.'/visibility', ['is_visible' => false])->assertForbidden();
            $this->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])->assertForbidden();
        }

        // Operator dengan master-data.options + menu kamar boleh mengakses /wards/options & /room-classes/options.
        $roomOptionsOperator = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_OPTIONS,
            User::MENU_MASTER_DATA_ROOMS,
        ])->create();
        Sanctum::actingAs($roomOptionsOperator);
        $this->getJson('/api/v1/master-data/room-classes/options')->assertOk();
        $this->getJson('/api/v1/master-data/wards/options')->assertOk();
        $this->getJson('/api/v1/master-data/buildings/options')->assertForbidden();

        // Operator dengan master-data.options + menu poliklinik/jadwal_dokter boleh mengakses /polyclinics/service-types.
        $polyOptionsOperator = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_OPTIONS,
            User::MENU_MASTER_DATA_POLYCLINICS,
        ])->create();
        Sanctum::actingAs($polyOptionsOperator);
        $this->getJson('/api/v1/master-data/polyclinics/service-types')->assertOk();

        // Reader SDM wajib punya menu per-modul masing-masing, namun izin silang antar menu ditolak 403.
        $employeeReader = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_READ,
            User::MENU_MASTER_DATA_EMPLOYEES,
        ])->create();
        Sanctum::actingAs($employeeReader);
        $this->getJson('/api/v1/master-data/employees')->assertOk();
        $this->getJson('/api/v1/master-data/doctors')->assertForbidden();
        $this->getJson('/api/v1/master-data/polyclinics')->assertForbidden();
        $this->getJson('/api/v1/master-data/doctor-schedules')->assertForbidden();

        // 3. Tulis saja (master-data.write + menu gedung)
        $writer = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_WRITE,
            User::MENU_MASTER_DATA_BUILDINGS,
        ])->create();
        Sanctum::actingAs($writer);

        $createRes = $this->postJson('/api/v1/master-data/buildings', ['name' => 'Gedung Writer'])->assertCreated();
        $createdId = (int) $createRes->json('data.id');
        $this->putJson('/api/v1/master-data/buildings/'.$createdId, ['name' => 'Gedung Writer Edit'])->assertOk();
        $this->deleteJson('/api/v1/master-data/buildings/'.$createdId)->assertSuccessful();
        $this->postJson('/api/v1/master-data/rooms', ['name' => 'Kamar Tanpa Menu'])->assertForbidden();

        $this->getJson('/api/v1/master-data/buildings')->assertForbidden();
        $this->getJson('/api/v1/lookups/provinces')->assertForbidden();
        $this->patchJson('/api/v1/master-data/procedures/'.$fixtures['procedure']->id.'/visibility', ['is_visible' => false])->assertForbidden();
        $this->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])->assertForbidden();

        // 4. Perubahan status saja (master-data.status)
        $statusUser = User::factory()->withPermissions([User::PERMISSION_MASTER_DATA_STATUS])->create();
        Sanctum::actingAs($statusUser);

        $this->patchJson('/api/v1/master-data/procedures/'.$fixtures['procedure']->id.'/visibility', ['is_visible' => false])->assertOk();
        $this->patchJson('/api/v1/master-data/procedure-categories/'.$fixtures['category']->id.'/status', ['is_active' => false])->assertOk();
        $this->assertDatabaseHas('medical_procedures', ['id' => $fixtures['procedure']->id, 'is_visible' => false]);

        $this->getJson('/api/v1/master-data/buildings')->assertForbidden();
        $this->postJson('/api/v1/master-data/buildings', ['name' => 'Gedung Status'])->assertForbidden();
        $this->getJson('/api/v1/lookups/provinces')->assertForbidden();
        $this->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])->assertForbidden();

        // 5. Ekspor saja (master-data.export)
        $exporter = User::factory()->withPermissions([User::PERMISSION_MASTER_DATA_EXPORT])->create();
        Sanctum::actingAs($exporter);

        $this->get('/api/v1/master-data/procedures/export', ['Accept' => 'application/json'])->assertOk();

        $this->getJson('/api/v1/master-data/procedures')->assertForbidden();
        $this->postJson('/api/v1/master-data/buildings', ['name' => 'Gedung Export'])->assertForbidden();
        $this->getJson('/api/v1/lookups/provinces')->assertForbidden();
        $this->patchJson('/api/v1/master-data/procedures/'.$fixtures['procedure']->id.'/visibility', ['is_visible' => true])->assertForbidden();

        $this->assertDatabaseHas('master_data_audit_logs', ['action' => 'create', 'user_id' => $writer->id]);
        $this->assertDatabaseHas('master_data_audit_logs', ['action' => 'update', 'user_id' => $writer->id]);
        $this->assertDatabaseHas('master_data_audit_logs', ['action' => 'delete', 'user_id' => $writer->id]);
        $this->assertDatabaseHas('master_data_audit_logs', ['action' => 'status', 'user_id' => $statusUser->id]);
        $this->assertDatabaseHas('master_data_audit_logs', ['action' => 'export', 'user_id' => $exporter->id]);
    }

    public function test_legacy_writes_require_mapped_tbl_user_without_id_1_fallback_and_record_audit_trails(): void
    {
        $this->configureIsolatedLegacyAuditSchema();

        // Legacy tbl_user ONLY has id = 107; there is NO user id = 1.
        DB::connection('legacy')->table('tbl_user')->insert([
            'id' => 107,
            'username' => 'master_admin_mapped',
            'nama' => 'Master Admin 107',
            'status' => '1',
            'deleted_at' => null,
        ]);

        DB::connection('legacy')->table('ref_kelompok_item_rad')->insert([
            'id' => 1,
            'nama' => 'Kelompok Foto Polos',
            'status' => '1',
        ]);

        // Unmapped admin must be rejected with 403 and MUST NOT fall back to id 1 or Laravel user id.
        $unmappedAdmin = User::factory()->admin()->create([
            'id' => 88,
            'username' => 'unmapped_master_admin',
        ]);
        Sanctum::actingAs($unmappedAdmin);

        $this->postJson('/api/v1/master-data/buildings', ['name' => 'Gedung Unmapped'])
            ->assertForbidden()
            ->assertJsonFragment(['message' => 'Identitas pengguna tidak terdaftar atau tidak dapat dipetakan ke database SIMRS.']);

        $this->postJson('/api/v1/master-data/laboratory-categories', ['name' => 'Lab Unmapped'])
            ->assertForbidden()
            ->assertJsonFragment(['message' => 'Identitas pengguna tidak terdaftar atau tidak dapat dipetakan ke database SIMRS.']);

        $this->postJson('/api/v1/master-data/radiology-items', ['name' => 'Rad Unmapped', 'radiology_item_group_id' => 1])
            ->assertForbidden()
            ->assertJsonFragment(['message' => 'Identitas pengguna tidak terdaftar atau tidak dapat dipetakan ke database SIMRS.']);

        $this->postJson('/api/v1/master-data/icd9-cms', ['code' => '88.01', 'name' => 'ICD Unmapped'])
            ->assertForbidden()
            ->assertJsonFragment(['message' => 'Identitas pengguna tidak terdaftar atau tidak dapat dipetakan ke database SIMRS.']);

        $this->assertSame(0, DB::connection('legacy')->table('ref_gedung')->count());
        $this->assertSame(0, DB::connection('legacy')->table('ref_kategori_lab')->count());
        $this->assertSame(0, DB::connection('legacy')->table('ref_item_rad')->count());
        $this->assertSame(0, DB::connection('legacy')->table('ref_icd_9')->count());

        // Mapped admin writes actual tbl_user.id (107) instead of 1, 0, or Laravel users.id (99).
        $mappedAdmin = User::factory()->admin()->create([
            'id' => 99,
            'username' => 'master_admin_mapped',
        ]);
        Sanctum::actingAs($mappedAdmin);

        $this->postJson('/api/v1/master-data/buildings', ['name' => 'Gedung Audited'])->assertCreated();
        $this->postJson('/api/v1/master-data/procedure-categories', ['name' => 'Kategori Audited'])->assertCreated();
        $this->postJson('/api/v1/master-data/laboratory-categories', ['name' => 'Kategori Lab Audited'])->assertCreated();
        $this->postJson('/api/v1/master-data/radiology-items', ['name' => 'Item Rad Audited', 'radiology_item_group_id' => 1])->assertCreated();
        $this->postJson('/api/v1/master-data/icd9-cms', ['code' => '99.11', 'name' => 'Prosedur Audited'])->assertCreated();
        $this->postJson('/api/v1/lookups/generic-medicines', ['name' => 'Generik Audited'])->assertCreated();

        $this->assertSame(107, (int) DB::connection('legacy')->table('ref_gedung')->value('id_user'));
        $this->assertSame(107, (int) DB::connection('legacy')->table('ref_kategori_tindakan')->value('id_user'));
        $this->assertSame(107, (int) DB::connection('legacy')->table('ref_kategori_lab')->value('id_user'));
        $this->assertSame(107, (int) DB::connection('legacy')->table('ref_item_rad')->value('id_user'));
        $this->assertSame(107, (int) DB::connection('legacy')->table('ref_icd_9')->value('id_user'));
        $this->assertSame(107, (int) DB::connection('legacy')->table('ref_generik')->value('id_user'));

        $this->assertDatabaseHas('master_data_audit_logs', [
            'user_id' => 99,
            'legacy_user_id' => 107,
            'username' => 'master_admin_mapped',
            'action' => 'create',
            'path' => 'api/v1/master-data/buildings',
            'status_code' => 201,
        ]);
        $this->assertDatabaseHas('master_data_audit_logs', [
            'user_id' => 99,
            'legacy_user_id' => 107,
            'action' => 'create',
            'path' => 'api/v1/lookups/generic-medicines',
            'status_code' => 201,
        ]);

        $legacyLogCount = DB::connection('legacy')->table('log_user')
            ->where('user', 'master_admin_mapped')
            ->where('log', 'like', '%legacy_user_id: 107%')
            ->count();
        $this->assertSame(6, $legacyLogCount);
    }

    /**
     * @return array<string, mixed>
     */
    private function seedInternalFixtures(): array
    {
        $province = Province::create(['name' => 'Jawa Tengah']);
        $building = Building::create(['name' => 'Gedung Awal', 'description' => 'Gedung uji']);
        RoomClass::create(['code' => 'KLS-1', 'name' => 'Kelas I']);
        $category = ProcedureCategory::factory()->create(['name' => 'Konsultasi Awal', 'is_active' => true]);
        $icd9 = Icd9Cm::create(['code' => '89.03', 'name' => 'Interview and evaluation', 'is_active' => true]);
        $procedure = MedicalProcedure::create([
            'code' => 'TND-001',
            'name' => 'Pemeriksaan Awal',
            'procedure_category_id' => $category->id,
            'icd9_cm_id' => $icd9->id,
            'is_visible' => true,
        ]);
        $polyclinic = Polyclinic::factory()->create(['name' => 'Poli Umum', 'is_active' => true]);
        $employee = Employee::create(['code' => 'PEG-01', 'name' => 'dr. Fixture', 'is_active' => true]);
        $specialization = Specialization::create(['code' => 'UMM', 'name' => 'Umum', 'is_active' => true]);
        $doctor = Doctor::create([
            'employee_id' => $employee->id,
            'specialization_id' => $specialization->id,
            'is_active' => true,
        ]);

        return compact('province', 'building', 'category', 'icd9', 'procedure', 'polyclinic', 'doctor');
    }

    private function configureIsolatedLegacyAuditSchema(): void
    {
        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        LegacyAccess::clearCache();

        $legacy = DB::connection('legacy');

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

        $legacy->statement('
            CREATE TABLE ref_gedung (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(100) NOT NULL,
                deskripsi TEXT NULL,
                status VARCHAR(1) DEFAULT "1",
                id_user INTEGER NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_lantai (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_gedung INTEGER NULL,
                nama VARCHAR(100) NULL,
                deskripsi TEXT NULL,
                status VARCHAR(1) DEFAULT "1",
                id_user INTEGER NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_bangsal (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_lantai INTEGER NULL,
                kode VARCHAR(10) NULL,
                nama VARCHAR(100) NULL,
                deskripsi TEXT NULL,
                status VARCHAR(1) DEFAULT "1",
                id_user INTEGER NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_kelas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(50) NULL,
                deskripsi VARCHAR(50) NULL,
                harga DECIMAL(10,0) NULL,
                status VARCHAR(1) DEFAULT "1",
                id_user INTEGER NULL,
                kode_aplicares VARCHAR(5) NULL,
                kode VARCHAR(10) NULL,
                kode_sirs VARCHAR(100) NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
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
                status VARCHAR(1) DEFAULT "1",
                id_user INTEGER NULL,
                status_update_aplicares SMALLINT DEFAULT 0,
                total_bed INTEGER NULL,
                total_bed_terpakai INTEGER NULL,
                total_bed_kosong INTEGER NULL,
                status_update_sirs SMALLINT DEFAULT 0,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_bed (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_kamar INTEGER NULL,
                nama VARCHAR(100) NULL,
                deskripsi TEXT NULL,
                tersedia VARCHAR(20) DEFAULT "kosong",
                status VARCHAR(1) DEFAULT "1",
                id_user INTEGER NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_kategori_tindakan (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(100) NOT NULL,
                deskripsi TEXT NULL,
                status INTEGER DEFAULT 1,
                id_user INTEGER NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_kategori_lab (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(255) NOT NULL,
                deskripsi TEXT NULL,
                tipe VARCHAR(50) NULL,
                status VARCHAR(1) DEFAULT "1",
                id_user INTEGER NULL,
                loinc_code TEXT NULL,
                loinc_url TEXT NULL,
                snomed_code TEXT NULL,
                snomed_url TEXT NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_kelompok_item_rad (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(255) NOT NULL,
                deskripsi TEXT NULL,
                status VARCHAR(1) DEFAULT "1",
                id_user INTEGER NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_item_rad (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(255) NOT NULL,
                id_kelompok_item_rad INTEGER NULL,
                status INTEGER DEFAULT 1,
                id_user INTEGER NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_icd_9 (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode VARCHAR(50) NOT NULL,
                nama VARCHAR(255) NOT NULL,
                status INTEGER DEFAULT 1,
                kode_inacbg VARCHAR(50) NULL,
                deskripsi_inacbg TEXT NULL,
                tarif_kelas1 REAL NULL,
                tarif_kelas2 REAL NULL,
                tarif_kelas3 REAL NULL,
                id_user INTEGER NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');

        $legacy->statement('
            CREATE TABLE ref_generik (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama_objek VARCHAR(255) NOT NULL,
                status VARCHAR(1) DEFAULT "1",
                id_user INTEGER NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');
    }
}
