<?php

namespace Tests\Feature\Api\V1;

use App\Models\MasterData\Bed;
use App\Models\MasterData\Building;
use App\Models\MasterData\Floor;
use App\Models\MasterData\Icd10Code;
use App\Models\MasterData\Icd9Cm;
use App\Models\MasterData\LaboratoryCategory;
use App\Models\MasterData\LaboratoryGroup as MasterDataLaboratoryGroup;
use App\Models\MasterData\LaboratoryItem;
use App\Models\MasterData\MedicalProcedure;
use App\Models\MasterData\Medicine;
use App\Models\MasterData\MedicineUnit;
use App\Models\MasterData\ProcedurePackage;
use App\Models\MasterData\RadiologyItem;
use App\Models\MasterData\RadiologyItemGroup;
use App\Models\MasterData\Room;
use App\Models\MasterData\RoomClass;
use App\Models\MasterData\Specialization;
use App\Models\MasterData\Ward;
use App\Models\MasterData\Warehouse;
use App\Models\Polyclinic;
use App\Models\ProcedureCategory;
use App\Models\User;
use App\Support\LegacyAccess;
use App\Support\LegacyUserPermissionMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ClinicalAccountAndLookupFlowTest extends TestCase
{
    use RefreshDatabase;

    private const CLINICAL_LOOKUP_ENDPOINTS = [
        '/api/v1/lookups/polyclinics',
        '/api/v1/lookups/doctors',
        '/api/v1/lookups/employees',
        '/api/v1/lookups/icd10',
        '/api/v1/lookups/icd9-cms',
        '/api/v1/lookups/procedures',
        '/api/v1/lookups/procedure-packages',
        '/api/v1/lookups/medicines',
        '/api/v1/lookups/medicine-packages',
        '/api/v1/lookups/medication-signas',
        '/api/v1/lookups/medicine-routes',
        '/api/v1/lookups/laboratory-groups',
        '/api/v1/lookups/laboratory-items',
        '/api/v1/lookups/radiology-items',
        '/api/v1/lookups/rooms',
        '/api/v1/lookups/room-classes',
        '/api/v1/lookups/beds',
        '/api/v1/lookups/warehouses',
        '/api/v1/lookups/specializations',
        '/api/v1/lookups/occupations',
        '/api/v1/lookups/guarantors',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        LegacyAccess::clearCache();
    }

    public function test_guest_and_unprivileged_user_cannot_access_clinical_examination_lookups(): void
    {
        foreach (self::CLINICAL_LOOKUP_ENDPOINTS as $endpoint) {
            $this->getJson($endpoint)->assertUnauthorized();
        }

        $plainUser = User::factory()->create([
            'role' => User::ROLE_USER,
            'permissions' => null,
        ]);

        foreach (self::CLINICAL_LOOKUP_ENDPOINTS as $endpoint) {
            $this->actingAs($plainUser)->getJson($endpoint)->assertForbidden();
        }
    }

    public function test_clinical_user_can_load_all_examination_lookups_in_internal_mode_without_master_data_access(): void
    {
        $clinicalUser = User::factory()->clinical()->create();

        Polyclinic::create([
            'code' => 'POLI-UM',
            'name' => 'Poli Umum',
            'service_type' => 'rawat-jalan',
            'is_active' => true,
        ]);
        Icd10Code::create(['code' => 'A09', 'name' => 'Diarrhoea and gastroenteritis', 'is_active' => true]);
        Icd9Cm::create(['code' => '99.21', 'name' => 'Injection of antibiotic', 'is_active' => true]);

        $procCat = ProcedureCategory::create(['name' => 'Tindakan Poliklinik']);
        MedicalProcedure::create([
            'code' => 'TND-01',
            'name' => 'Konsultasi Dokter',
            'is_visible' => true,
            'procedure_category_id' => $procCat->id,
        ]);
        ProcedurePackage::create(['name' => 'Paket MCU Dasar', 'total_amount' => 250000, 'is_active' => true]);

        $unit = MedicineUnit::create(['name' => 'Tablet', 'is_active' => true]);
        $medicine = Medicine::create([
            'code' => 'MED-01',
            'name' => 'Paracetamol 500mg',
            'medicine_unit_id' => $unit->id,
            'selling_price_per_unit' => 2500,
            'is_active' => true,
        ]);

        $pkgId = DB::table('medicine_packages')->insertGetId([
            'name' => 'Paket Demam',
            'price' => 15000,
            'quantity' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('medicine_package_items')->insert([
            'medicine_package_id' => $pkgId,
            'medicine_id' => $medicine->id,
            'quantity' => 5,
            'unit_price' => 2500,
            'subtotal' => 12500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('medication_signas')->insert([
            'name' => '3 x 1 Sesudah Makan',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('medicine_routes')->insert([
            'name' => 'Oral',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $labCat = LaboratoryCategory::create(['name' => 'Hematologi', 'is_active' => true]);
        $labItem = LaboratoryItem::create([
            'name' => 'Hemoglobin',
            'reference_value' => '13-17',
            'unit' => 'g/dL',
            'is_active' => true,
        ]);
        $labGroup = MasterDataLaboratoryGroup::create([
            'laboratory_category_id' => $labCat->id,
            'name' => 'Darah Lengkap',
            'price' => 95000,
            'is_active' => true,
        ]);
        $labGroup->items()->attach($labItem->id);

        $radGroup = RadiologyItemGroup::create(['name' => 'Rontgen Polos', 'is_active' => true]);
        RadiologyItem::create([
            'radiology_item_group_id' => $radGroup->id,
            'name' => 'Thorax PA',
            'is_active' => true,
        ]);

        Specialization::factory()->create(['name' => 'Bedah Umum', 'is_active' => true]);
        Warehouse::create(['code' => 'GDG-F', 'name' => 'Gudang Farmasi', 'is_active' => true]);

        $building = Building::create(['kode' => 'GD1', 'nama' => 'Gedung Utama', 'status' => '1']);
        $floor = Floor::create(['id_gedung' => $building->id, 'nama' => 'Lantai 2', 'status' => '1']);
        $ward = Ward::create(['id_lantai' => $floor->id, 'nama' => 'Bangsal Bedah', 'status' => '1']);
        $roomClass = RoomClass::create(['kode' => 'VIP', 'nama' => 'VIP', 'tarif' => 500000, 'status' => '1']);
        $room = Room::create([
            'id_bangsal' => $ward->id,
            'id_kelas' => $roomClass->id,
            'kode' => 'KMR-01',
            'nama' => 'OK 01',
            'status' => '1',
        ]);
        Bed::create(['id_kamar' => $room->id, 'nama' => 'Bed OK 1', 'status' => '1', 'available' => 'Y']);

        foreach (self::CLINICAL_LOOKUP_ENDPOINTS as $endpoint) {
            $response = $this->actingAs($clinicalUser)->getJson($endpoint);
            $response->assertOk();
        }

        // Verifikasi payload penting Examination terbaca lengkap dari lookup
        $this->actingAs($clinicalUser)
            ->getJson('/api/v1/lookups/polyclinics')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Poli Umum']);

        $this->actingAs($clinicalUser)
            ->getJson('/api/v1/lookups/medicine-packages')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Paket Demam', 'medicine_id' => $medicine->id]);

        $this->actingAs($clinicalUser)
            ->getJson('/api/v1/lookups/medication-signas')
            ->assertOk()
            ->assertJsonFragment(['name' => '3 x 1 Sesudah Makan']);

        $this->actingAs($clinicalUser)
            ->getJson('/api/v1/lookups/rooms')
            ->assertOk()
            ->assertJsonFragment(['name' => 'OK 01', 'room_class_id' => $roomClass->id]);

        $this->actingAs($clinicalUser)
            ->getJson('/api/v1/lookups/beds')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Bed OK 1', 'room_id' => $room->id]);

        // Akun klinis tetap DILARANG membuka /master-data/* (read/write/delete)
        $this->actingAs($clinicalUser)->getJson('/api/v1/master-data/polyclinics')->assertForbidden();
        $this->actingAs($clinicalUser)->getJson('/api/v1/master-data/procedures')->assertForbidden();
        $this->actingAs($clinicalUser)->getJson('/api/v1/master-data/rooms')->assertForbidden();
        $this->actingAs($clinicalUser)->postJson('/api/v1/master-data/buildings', ['code' => 'X', 'name' => 'X'])->assertForbidden();
    }

    public function test_legacy_procedure_and_package_lookups_return_tariff_and_procedure_ids_for_clinical_user(): void
    {
        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE ref_kategori_tindakan (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(255), status INTEGER DEFAULT 1, created_at DATETIME, updated_at DATETIME, deleted_at DATETIME)');
        $legacy->statement('CREATE TABLE ref_jenis_tarif (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(255), kode VARCHAR(50), status INTEGER DEFAULT 1, deleted_at DATETIME)');
        $legacy->statement('CREATE TABLE ref_tarif_tindakan (id INTEGER PRIMARY KEY AUTOINCREMENT, id_jenis_tarif INTEGER, id_kategori INTEGER, nama VARCHAR(255), kode VARCHAR(100), harga INTEGER, satuan VARCHAR(50), status VARCHAR(5) DEFAULT "1", created_at DATETIME, updated_at DATETIME, deleted_at DATETIME, id_user INTEGER, icd9_code VARCHAR(50))');
        $legacy->statement('CREATE TABLE ref_paket_tindakan (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(255), status VARCHAR(5) DEFAULT "1", id_user INTEGER, created_at DATETIME, updated_at DATETIME, deleted_at DATETIME)');
        $legacy->statement('CREATE TABLE map_paket_tindakan (id INTEGER PRIMARY KEY AUTOINCREMENT, id_ref_paket_tindakan INTEGER, id_ref_tarif_tindakan INTEGER, jumlah INTEGER DEFAULT 1, subtotal INTEGER DEFAULT 0, status VARCHAR(5) DEFAULT "1", id_user INTEGER, created_at DATETIME, updated_at DATETIME, deleted_at DATETIME)');
        LegacyAccess::clearCache();

        $legacy->table('ref_kategori_tindakan')->insert(['id' => 1, 'nama' => 'Poliklinik', 'status' => 1]);
        $legacy->table('ref_jenis_tarif')->insert(['id' => 1, 'nama' => 'Rawat Jalan', 'kode' => 'RJ', 'status' => 1]);
        $legacy->table('ref_tarif_tindakan')->insert([
            'id' => 10,
            'id_jenis_tarif' => 1,
            'id_kategori' => 1,
            'nama' => 'Jahit Luka Ringan',
            'kode' => 'TND-10',
            'harga' => 85000,
            'status' => '1',
        ]);
        $legacy->table('ref_paket_tindakan')->insert([
            'id' => 20,
            'nama' => 'Paket Jahit Luka',
            'status' => '1',
        ]);
        $legacy->table('map_paket_tindakan')->insert([
            'id' => 1,
            'id_ref_paket_tindakan' => 20,
            'id_ref_tarif_tindakan' => 10,
            'jumlah' => 1,
            'status' => '1',
        ]);

        $clinicalUser = User::factory()->clinical()->create();

        $this->actingAs($clinicalUser)
            ->getJson('/api/v1/lookups/procedures')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Jahit Luka Ringan')
            ->assertJsonPath('data.0.tariff', 85000);

        $this->actingAs($clinicalUser)
            ->getJson('/api/v1/lookups/procedure-packages')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Paket Jahit Luka')
            ->assertJsonPath('data.0.items_summary.0.medical_procedure_id', 10)
            ->assertJsonPath('data.0.items_summary.0.procedure_code', 'TND-10');
    }

    public function test_login_and_artisan_command_map_legacy_accounts_from_simrs_groups_fail_closed(): void
    {
        $this->createLegacyUserSchema();

        DB::connection('legacy')->table('tbl_user_group')->insert([
            ['id' => 1, 'nama' => 'admin', 'deskripsi' => 'Admin', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 2, 'nama' => 'pendaftaran', 'deskripsi' => 'Pendaftaran', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 5, 'nama' => 'Dokter', 'deskripsi' => 'Dokter', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 20, 'nama' => 'APOTEKER', 'deskripsi' => 'Apoteker', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 24, 'nama' => 'KEPEGAWAIAN', 'deskripsi' => 'HR', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);

        DB::connection('legacy')->table('tbl_user')->insert([
            ['id' => 101, 'username' => 'dr.andhika', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 102, 'username' => 'apt.sari', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 103, 'username' => 'admin.simrs', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 104, 'username' => 'hrd.staff', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);

        DB::connection('legacy')->table('tbl_user_privileges')->insert([
            ['id' => 1, 'id_user' => 101, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 2, 'id_user' => 102, 'id_user_group' => 20, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 3, 'id_user' => 103, 'id_user_group' => 1, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 4, 'id_user' => 104, 'id_user_group' => 24, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);

        $doctorLegacyUser = User::factory()->create([
            'username' => 'dr.andhika',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => Hash::make('secret123'),
        ]);
        $pharmacistUser = User::factory()->create([
            'username' => 'apt.sari',
            'role' => User::ROLE_USER,
            'permissions' => null,
        ]);
        $adminLegacyUser = User::factory()->create([
            'username' => 'admin.simrs',
            'role' => User::ROLE_USER,
            'permissions' => null,
        ]);
        $hrUser = User::factory()->create([
            'username' => 'hrd.staff',
            'role' => User::ROLE_USER,
            'permissions' => null,
        ]);
        $indonesianRoleUser = User::factory()->create([
            'username' => 'bidan.rina',
            'role' => 'Perawat VK',
            'permissions' => null,
        ]);
        $plainGuestUser = User::factory()->create([
            'username' => 'plain.unmapped',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => Hash::make('secret123'),
        ]);
        $explicitLockedUser = User::factory()->create([
            'username' => 'locked.explicit',
            'role' => 'clinical',
            'permissions' => [],
        ]);

        // Role alias SIMRS (mis. 'Perawat VK') langsung berfungsi untuk /lookups/* tapi ditolak di /master-data/*
        $this->actingAs($indonesianRoleUser)->getJson('/api/v1/lookups/polyclinics')->assertOk();
        $this->actingAs($indonesianRoleUser)->getJson('/api/v1/master-data/polyclinics')->assertForbidden();
        $this->app['auth']->forgetGuards();

        // Login akun plain tanpa relasi SIMRS TIDAK boleh dipromosikan (fail-closed)
        Cache::put('captcha_c1', Hash::make('ABCD'), now()->addMinutes(5));
        $plainLogin = $this->postJson('/api/v1/auth/login', [
            'username' => 'plain.unmapped',
            'password' => 'secret123',
            'captcha_id' => 'c1',
            'captcha_answer' => 'ABCD',
        ]);
        $plainLogin->assertOk();
        $this->assertSame('user', $plainLogin->json('data.user.role'));
        $this->assertNull($plainLogin->json('data.user.permissions'));
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', [
            'Authorization' => 'Bearer '.$plainLogin->json('data.token'),
        ])->assertForbidden();

        // Login akun dokter lama otomatis memetakan role & permissions lalu membuka /lookups/* Pemeriksaan
        Cache::put('captcha_c2', Hash::make('EFGH'), now()->addMinutes(5));
        $docLogin = $this->postJson('/api/v1/auth/login', [
            'username' => 'dr.andhika',
            'password' => 'secret123',
            'captcha_id' => 'c2',
            'captcha_answer' => 'EFGH',
        ]);
        $docLogin->assertOk();
        $this->assertSame('doctor', $docLogin->json('data.user.role'));
        $this->assertSame([User::PERMISSION_MASTER_DATA_OPTIONS], $docLogin->json('data.user.permissions'));

        $docToken = $docLogin->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$docToken])->assertOk();
        $this->getJson('/api/v1/lookups/procedures', ['Authorization' => 'Bearer '.$docToken])->assertOk();
        $this->getJson('/api/v1/lookups/medicines', ['Authorization' => 'Bearer '.$docToken])->assertOk();
        $this->getJson('/api/v1/lookups/rooms', ['Authorization' => 'Bearer '.$docToken])->assertOk();
        $this->getJson('/api/v1/lookups/beds', ['Authorization' => 'Bearer '.$docToken])->assertOk();
        $this->getJson('/api/v1/master-data/polyclinics', ['Authorization' => 'Bearer '.$docToken])->assertForbidden();

        // Dry-run command tidak mengubah DB
        $this->assertSame(0, Artisan::call('simrs:map-legacy-permissions', ['--dry-run' => true]));
        $this->assertSame('user', $pharmacistUser->fresh()->role);
        $this->assertNull($pharmacistUser->fresh()->permissions);

        // Apply command memetakan akun SIMRS + role alias, membiarkan HRD/plain tetap unmapped, dan tidak menimpa permissions eksplisit []
        $mapper = app(LegacyUserPermissionMapper::class);
        $summary = $mapper->syncAll(dryRun: false);
        $this->assertSame(3, $summary['updated']); // apt.sari, admin.simrs, bidan.rina

        $pharmacistUser->refresh();
        $adminLegacyUser->refresh();
        $indonesianRoleUser->refresh();
        $hrUser->refresh();
        $plainGuestUser->refresh();
        $explicitLockedUser->refresh();

        $this->assertSame('pharmacist', $pharmacistUser->role);
        $this->assertSame([User::PERMISSION_MASTER_DATA_OPTIONS], $pharmacistUser->permissions);

        $this->assertSame(User::ROLE_ADMIN, $adminLegacyUser->role);
        $this->assertSame(User::MASTER_DATA_PERMISSIONS, $adminLegacyUser->permissions);
        $this->actingAs($adminLegacyUser)->getJson('/api/v1/master-data/polyclinics')->assertOk();

        $this->assertSame('nurse', $indonesianRoleUser->role);
        $this->assertSame([User::PERMISSION_MASTER_DATA_OPTIONS], $indonesianRoleUser->permissions);

        // Grup non-klinis (KEPEGAWAIAN), plain user, dan user dg permissions=[] tetap fail-closed
        $this->assertSame(User::ROLE_USER, $hrUser->role);
        $this->assertNull($hrUser->permissions);
        $this->assertSame(User::ROLE_USER, $plainGuestUser->role);
        $this->assertNull($plainGuestUser->permissions);
        $this->assertSame([], $explicitLockedUser->permissions);
        $this->app['auth']->forgetGuards();
        $this->actingAs($explicitLockedUser)->getJson('/api/v1/lookups/polyclinics')->assertForbidden();
    }

    public function test_login_revokes_permissions_when_simrs_group_is_disabled_after_initial_mapping_and_restores_when_reactivated(): void
    {
        $this->createLegacyUserSchema();

        DB::connection('legacy')->table('tbl_user_group')->insert([
            ['id' => 5, 'nama' => 'Dokter', 'deskripsi' => 'Dokter', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        DB::connection('legacy')->table('tbl_user')->insert([
            ['id' => 201, 'username' => 'dr.revoked', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        DB::connection('legacy')->table('tbl_user_privileges')->insert([
            ['id' => 21, 'id_user' => 201, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);

        $doctorUser = User::factory()->create([
            'username' => 'dr.revoked',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => Hash::make('secret123'),
        ]);

        // 1. Login pertama memetakan akun ke role `doctor` + izin lookup klinis.
        $firstLogin = $this->loginViaApi('dr.revoked', 'secret123', 'rev-cap-1');
        $firstLogin->assertOk();
        $this->assertSame('doctor', $firstLogin->json('data.user.role'));
        $this->assertSame([User::PERMISSION_MASTER_DATA_OPTIONS], $firstLogin->json('data.user.permissions'));

        $firstToken = (string) $firstLogin->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$firstToken])->assertOk();

        // 2. Nonaktifkan grup SIMRS di database legacy setelah pemetaan pertama.
        DB::connection('legacy')->table('tbl_user_group')
            ->where('id', 5)
            ->update([
                'status' => 0,
                'deleted_at' => '2026-12-02 10:00:00',
            ]);

        // 3. Login berikutnya otomatis mencabut izin pada tabel users serta menolak akses lookup.
        $secondLogin = $this->loginViaApi('dr.revoked', 'secret123', 'rev-cap-2');
        $secondLogin->assertOk();
        $this->assertSame(User::ROLE_USER, $secondLogin->json('data.user.role'));
        $this->assertSame([], $secondLogin->json('data.user.permissions'));

        $doctorUser->refresh();
        $this->assertSame(User::ROLE_USER, $doctorUser->role);
        $this->assertSame([], $doctorUser->permissions);

        $secondToken = (string) $secondLogin->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$firstToken])->assertForbidden();
        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$secondToken])->assertForbidden();
        $this->getJson('/api/v1/master-data/polyclinics', ['Authorization' => 'Bearer '.$secondToken])->assertForbidden();

        // 4. Jika grup SIMRS diaktifkan kembali, login berikutnya memulihkan izin otomatis.
        DB::connection('legacy')->table('tbl_user_group')
            ->where('id', 5)
            ->update([
                'status' => 1,
                'deleted_at' => '0000-00-00 00:00:00',
            ]);

        $thirdLogin = $this->loginViaApi('dr.revoked', 'secret123', 'rev-cap-3');
        $thirdLogin->assertOk();
        $this->assertSame('doctor', $thirdLogin->json('data.user.role'));
        $this->assertSame([User::PERMISSION_MASTER_DATA_OPTIONS], $thirdLogin->json('data.user.permissions'));

        $thirdToken = (string) $thirdLogin->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$thirdToken])->assertOk();
    }

    public function test_sync_command_reflects_simrs_group_demotion_privilege_revocation_and_user_deactivation(): void
    {
        $this->createLegacyUserSchema();

        DB::connection('legacy')->table('tbl_user_group')->insert([
            ['id' => 1, 'nama' => 'admin', 'deskripsi' => 'Admin', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 5, 'nama' => 'Dokter', 'deskripsi' => 'Dokter', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 17, 'nama' => 'Perawat', 'deskripsi' => 'Perawat', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        DB::connection('legacy')->table('tbl_user')->insert([
            ['id' => 301, 'username' => 'admin.demoted', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 302, 'username' => 'dr.privoff', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 303, 'username' => 'nurse.useroff', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        DB::connection('legacy')->table('tbl_user_privileges')->insert([
            ['id' => 31, 'id_user' => 301, 'id_user_group' => 1, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 32, 'id_user' => 302, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 33, 'id_user' => 303, 'id_user_group' => 17, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);

        $adminDemoted = User::factory()->create(['username' => 'admin.demoted', 'role' => User::ROLE_USER, 'permissions' => null]);
        $doctorPrivOff = User::factory()->create(['username' => 'dr.privoff', 'role' => User::ROLE_USER, 'permissions' => null]);
        $nurseUserOff = User::factory()->create(['username' => 'nurse.useroff', 'role' => User::ROLE_USER, 'permissions' => null]);
        $localExplicitLock = User::factory()->create(['username' => 'local.locked', 'role' => User::ROLE_CLINICAL, 'permissions' => []]);

        $mapper = app(LegacyUserPermissionMapper::class);
        $initial = $mapper->syncAll();
        $this->assertSame(3, $initial['updated']);
        $this->assertSame(0, $initial['revoked']);

        // Ubah admin -> Dokter, matikan tbl_user_privileges dr.privoff, dan nonaktifkan tbl_user nurse.useroff.
        DB::connection('legacy')->table('tbl_user_privileges')->where('id', 31)->update(['id_user_group' => 5]);
        DB::connection('legacy')->table('tbl_user_privileges')->where('id', 32)->update(['status' => 0]);
        DB::connection('legacy')->table('tbl_user')->where('id', 303)->update(['status' => '0', 'is_active' => 0]);

        $dryRun = $mapper->syncAll(dryRun: true);
        $this->assertSame(1, $dryRun['updated']);
        $this->assertSame(2, $dryRun['revoked']);
        $this->assertSame(User::ROLE_ADMIN, $adminDemoted->fresh()->role);

        $this->assertSame(0, Artisan::call('simrs:map-legacy-permissions'));

        $adminDemoted->refresh();
        $doctorPrivOff->refresh();
        $nurseUserOff->refresh();
        $localExplicitLock->refresh();

        $this->assertSame('doctor', $adminDemoted->role);
        $this->assertSame([User::PERMISSION_MASTER_DATA_OPTIONS], $adminDemoted->permissions);
        $this->actingAs($adminDemoted)->getJson('/api/v1/master-data/polyclinics')->assertForbidden();
        $this->actingAs($adminDemoted)->getJson('/api/v1/lookups/polyclinics')->assertOk();

        $this->assertSame(User::ROLE_USER, $doctorPrivOff->role);
        $this->assertSame([], $doctorPrivOff->permissions);
        $this->app['auth']->forgetGuards();
        $this->actingAs($doctorPrivOff)->getJson('/api/v1/lookups/polyclinics')->assertForbidden();

        $this->assertSame(User::ROLE_USER, $nurseUserOff->role);
        $this->assertSame([], $nurseUserOff->permissions);
        $this->app['auth']->forgetGuards();
        $this->actingAs($nurseUserOff)->getJson('/api/v1/lookups/polyclinics')->assertForbidden();

        // Akun lokal non-SIMRS dengan permissions=[] tetap tidak tersentuh.
        $this->assertSame(User::ROLE_CLINICAL, $localExplicitLock->role);
        $this->assertSame([], $localExplicitLock->permissions);
    }

    public function test_active_session_immediately_reflects_simrs_revocation_demotion_and_reactivation_without_relogin(): void
    {
        $this->createLegacyUserSchema();

        DB::connection('legacy')->table('tbl_user_group')->insert([
            ['id' => 1, 'nama' => 'admin', 'deskripsi' => 'Admin', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 5, 'nama' => 'Dokter', 'deskripsi' => 'Dokter', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        DB::connection('legacy')->table('tbl_user')->insert([
            ['id' => 401, 'username' => 'dr.active', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 402, 'username' => 'adm.active', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        DB::connection('legacy')->table('tbl_user_privileges')->insert([
            ['id' => 41, 'id_user' => 401, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 42, 'id_user' => 402, 'id_user_group' => 1, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);

        $doctorUser = User::factory()->create([
            'username' => 'dr.active',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => Hash::make('secret123'),
        ]);
        $adminUser = User::factory()->create([
            'username' => 'adm.active',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => Hash::make('secret123'),
        ]);

        $docLogin = $this->loginViaApi('dr.active', 'secret123', 'act-cap-1')->assertOk();
        $docToken = (string) $docLogin->json('data.token');
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP, $docLogin->json('data.user.permission_source'));

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$docToken])->assertOk();

        // Nonaktifkan grup Dokter di SIMRS TANPA login ulang & TANPA menjalankan perintah sinkronisasi.
        DB::connection('legacy')->table('tbl_user_group')
            ->where('id', 5)
            ->update(['status' => 0]);

        // Sesi aktif (termasuk guard cache yang masih memegang user token) langsung ditolak 403 dan /me terbarui.
        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$docToken])->assertForbidden();
        $meAfterRevoke = $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$docToken])->assertOk();
        $this->assertSame(User::ROLE_USER, $meAfterRevoke->json('data.role'));
        $this->assertSame([], $meAfterRevoke->json('data.permissions'));
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $meAfterRevoke->json('data.permission_source'));

        $doctorUser->refresh();
        $this->assertSame(User::ROLE_USER, $doctorUser->role);
        $this->assertSame([], $doctorUser->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $doctorUser->permission_source);

        // Aktifkan kembali grup Dokter -> sesi aktif langsung pulih tanpa login ulang.
        DB::connection('legacy')->table('tbl_user_group')
            ->where('id', 5)
            ->update(['status' => 1]);

        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$docToken])->assertOk();
        $meAfterRestore = $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$docToken])->assertOk();
        $this->assertSame('doctor', $meAfterRestore->json('data.role'));
        $this->assertSame([User::PERMISSION_MASTER_DATA_OPTIONS], $meAfterRestore->json('data.permissions'));
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP, $meAfterRestore->json('data.permission_source'));

        // Uji juga penurunan hak admin -> dokter pada sesi aktif admin tanpa login ulang.
        $this->app['auth']->forgetGuards();
        $adminLogin = $this->loginViaApi('adm.active', 'secret123', 'act-cap-2')->assertOk();
        $adminToken = (string) $adminLogin->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/master-data/polyclinics', ['Authorization' => 'Bearer '.$adminToken])->assertOk();

        DB::connection('legacy')->table('tbl_user_privileges')
            ->where('id', 42)
            ->update(['id_user_group' => 5]);

        $this->getJson('/api/v1/master-data/polyclinics', ['Authorization' => 'Bearer '.$adminToken])->assertForbidden();
        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$adminToken])->assertOk();

        $adminUser->refresh();
        $this->assertSame('doctor', $adminUser->role);
        $this->assertSame([User::PERMISSION_MASTER_DATA_OPTIONS], $adminUser->permissions);
    }

    public function test_hard_deleting_simrs_user_row_revokes_stored_permissions_across_active_session_login_and_sync(): void
    {
        $this->createLegacyUserSchema();

        DB::connection('legacy')->table('tbl_user_group')->insert([
            ['id' => 5, 'nama' => 'Dokter', 'deskripsi' => 'Dokter', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        DB::connection('legacy')->table('tbl_user')->insert([
            ['id' => 501, 'username' => 'dr.deleted.session', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 502, 'username' => 'dr.deleted.sync', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        DB::connection('legacy')->table('tbl_user_privileges')->insert([
            ['id' => 51, 'id_user' => 501, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 52, 'id_user' => 502, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);

        $sessionUser = User::factory()->create([
            'username' => 'dr.deleted.session',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => Hash::make('secret123'),
        ]);
        $syncUser = User::factory()->create([
            'username' => 'dr.deleted.sync',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => Hash::make('secret123'),
        ]);
        $localAdmin = User::factory()->admin()->create([
            'username' => 'local.admin.safe',
        ]);

        // 1. Kedua akun SIMRS dipetakan awal dan sumber izin `simrs_user_group` tercatat.
        $loginResponse = $this->loginViaApi('dr.deleted.session', 'secret123', 'del-cap-1')->assertOk();
        $sessionToken = (string) $loginResponse->json('data.token');

        $mapper = app(LegacyUserPermissionMapper::class);
        $firstSync = $mapper->syncAll();
        $this->assertSame(1, $firstSync['updated']); // dr.deleted.sync
        $this->assertSame(1, $firstSync['unchanged']); // dr.deleted.session
        $this->assertSame(1, $firstSync['skipped']); // local.admin.safe

        $sessionUser->refresh();
        $syncUser->refresh();
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP, $sessionUser->permission_source);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP, $syncUser->permission_source);

        // 2. Hapus permanen kedua baris akun dari `tbl_user` SIMRS (bukan sekadar status=0).
        DB::connection('legacy')->table('tbl_user')->whereIn('id', [501, 502])->delete();

        // 3. Sesi aktif dr.deleted.session langsung dicabut tanpa login ulang atau CLI sync.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$sessionToken])->assertForbidden();

        // Logout tetap berfungsi walau hak akun telah dicabut.
        $this->postJson('/api/v1/auth/logout', [], ['Authorization' => 'Bearer '.$sessionToken])->assertOk();

        // 4. Jalur syncAll() tetap mengevaluasi & mencabut dr.deleted.sync (tidak di-skip!),
        //    sementara akun lokal non-SIMRS (local.admin.safe) tetap terlindungi.
        $secondSync = $mapper->syncAll();
        $this->assertSame(1, $secondSync['revoked']); // dr.deleted.sync
        $this->assertSame(1, $secondSync['unchanged']); // dr.deleted.session (sudah revoked oleh sesi aktif)
        $this->assertSame(1, $secondSync['skipped']); // local.admin.safe

        $sessionUser->refresh();
        $syncUser->refresh();
        $localAdmin->refresh();

        $this->assertSame(User::ROLE_USER, $sessionUser->role);
        $this->assertSame([], $sessionUser->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $sessionUser->permission_source);

        $this->assertSame(User::ROLE_USER, $syncUser->role);
        $this->assertSame([], $syncUser->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $syncUser->permission_source);

        $this->assertSame(User::ROLE_ADMIN, $localAdmin->role);
        $this->assertSame(User::ADMIN_DEFAULT_PERMISSIONS, $localAdmin->permissions);
        $this->assertNull($localAdmin->permission_source);

        // 5. Jika baris SIMRS dipulihkan/ditambahkan kembali, login berikutnya otomatis memulihkan hak.
        DB::connection('legacy')->table('tbl_user')->insert([
            'id' => 501,
            'username' => 'dr.deleted.session',
            'status' => '1',
            'is_active' => 1,
            'deleted_at' => '0000-00-00 00:00:00',
        ]);
        $reLogin = $this->loginViaApi('dr.deleted.session', 'secret123', 'del-cap-2')->assertOk();
        $this->assertSame('doctor', $reLogin->json('data.user.role'));
        $this->assertSame([User::PERMISSION_MASTER_DATA_OPTIONS], $reLogin->json('data.user.permissions'));
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP, $reLogin->json('data.user.permission_source'));
    }

    public function test_simrs_managed_account_is_denied_and_revoked_when_simrs_authorization_tables_are_incomplete(): void
    {
        $this->createLegacyUserSchema();

        DB::connection('legacy')->table('tbl_user_group')->insert([
            ['id' => 1, 'nama' => 'admin', 'deskripsi' => 'Admin', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 5, 'nama' => 'Dokter', 'deskripsi' => 'Dokter', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        DB::connection('legacy')->table('tbl_user')->insert([
            ['id' => 601, 'username' => 'dr.incomplete', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 602, 'username' => 'adm.incomplete', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        DB::connection('legacy')->table('tbl_user_privileges')->insert([
            ['id' => 61, 'id_user' => 601, 'id_user_group' => 5, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 62, 'id_user' => 602, 'id_user_group' => 1, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);

        $doctorUser = User::factory()->create([
            'username' => 'dr.incomplete',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => Hash::make('secret123'),
        ]);
        $adminSimrsUser = User::factory()->create([
            'username' => 'adm.incomplete',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => Hash::make('secret123'),
        ]);
        $directCheckUser = User::factory()->create([
            'username' => 'dr.direct.check',
            'role' => 'doctor',
            'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP,
        ]);
        $localAdmin = User::factory()->admin()->create([
            'username' => 'local.admin.unaffected',
        ]);

        $docLogin = $this->loginViaApi('dr.incomplete', 'secret123', 'inc-cap-1')->assertOk();
        $docToken = (string) $docLogin->json('data.token');
        app(LegacyUserPermissionMapper::class)->syncUser($adminSimrsUser);
        $adminSimrsUser->refresh();

        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP, $adminSimrsUser->permission_source);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$docToken])->assertOk();
        $this->assertTrue($directCheckUser->hasPermission(User::PERMISSION_MASTER_DATA_OPTIONS));

        // 1. Hapus tabel `tbl_user_group` agar tabel otorisasi SIMRS menjadi tidak lengkap (uji juga sebelum clearCache).
        DB::connection('legacy')->statement('DROP TABLE tbl_user_group');

        $this->getJson('/api/v1/lookups/polyclinics', ['Authorization' => 'Bearer '.$docToken])->assertForbidden();
        $meRes = $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$docToken])->assertOk();
        $this->assertSame(User::ROLE_USER, $meRes->json('data.role'));
        $this->assertSame([], $meRes->json('data.permissions'));
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $meRes->json('data.permission_source'));

        $doctorUser->refresh();
        $this->assertSame(User::ROLE_USER, $doctorUser->role);
        $this->assertSame([], $doctorUser->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $doctorUser->permission_source);

        // Pemeriksaan izin langsung pada model User juga fail-closed saat tabel otorisasi tidak lengkap.
        LegacyAccess::clearCache();
        $this->assertFalse($directCheckUser->hasPermission(User::PERMISSION_MASTER_DATA_OPTIONS));

        // 2. Hapus `tbl_user_privileges` juga, lalu pastikan syncAll() tetap mencabut `adm.incomplete`
        //    sementara akun lokal non-SIMRS (`local.admin.unaffected`) tetap berjalan normal.
        DB::connection('legacy')->statement('DROP TABLE tbl_user_privileges');
        LegacyAccess::clearCache();

        $summary = app(LegacyUserPermissionMapper::class)->syncAll();
        $this->assertSame(2, $summary['revoked']); // adm.incomplete + dr.direct.check

        $adminSimrsUser->refresh();
        $this->assertSame(User::ROLE_USER, $adminSimrsUser->role);
        $this->assertSame([], $adminSimrsUser->permissions);
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED, $adminSimrsUser->permission_source);

        $this->app['auth']->forgetGuards();
        $this->actingAs($localAdmin)->getJson('/api/v1/master-data/polyclinics')->assertOk();
    }

    private function loginViaApi(string $username, string $password, string $captchaId)
    {
        Cache::put('captcha_'.$captchaId, Hash::make('ABCD'), now()->addMinutes(5));

        return $this->postJson('/api/v1/auth/login', [
            'username' => $username,
            'password' => $password,
            'captcha_id' => $captchaId,
            'captcha_answer' => 'ABCD',
        ]);
    }

    private function createLegacyUserSchema(): void
    {
        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE IF NOT EXISTS tbl_user (id INTEGER PRIMARY KEY AUTOINCREMENT, id_pegawai INTEGER NULL, nama VARCHAR(255) NULL, username VARCHAR(255) NOT NULL, status VARCHAR(5) DEFAULT "1", is_active INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE IF NOT EXISTS tbl_user_group (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, deskripsi TEXT NULL, status INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE IF NOT EXISTS tbl_user_privileges (id INTEGER PRIMARY KEY AUTOINCREMENT, id_user INTEGER NOT NULL, id_user_group INTEGER NOT NULL, status INTEGER DEFAULT 1, is_default INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        LegacyAccess::clearCache();
    }

    public function test_simrs_menu_privileges_from_tbl_user_access_privileges_and_grant_permissions_menu_tokens_are_synced_and_enforced(): void
    {
        $this->createLegacyUserSchema();
        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE IF NOT EXISTS tbl_user_modul (id INTEGER PRIMARY KEY AUTOINCREMENT, nama_modul VARCHAR(255) NOT NULL, link_modul TEXT NOT NULL, status INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE IF NOT EXISTS tbl_user_access_privileges (id INTEGER PRIMARY KEY AUTOINCREMENT, id_user_group INTEGER NOT NULL, id_modul INTEGER NOT NULL, status INTEGER DEFAULT 1, deleted_at DATETIME NULL)');
        LegacyAccess::clearCache();

        $legacy->table('tbl_user_group')->insert([
            ['id' => 1, 'nama' => 'admin', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 17, 'nama' => 'Perawat', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user_modul')->insert([
            ['id' => 11, 'nama_modul' => 'Gedung', 'link_modul' => 'masterdata/gedung/', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 18, 'nama_modul' => 'Kamar', 'link_modul' => 'masterdata/kamar/', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 19, 'nama_modul' => 'Bed', 'link_modul' => 'masterdata/bed/', 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user_access_privileges')->insert([
            // Admin group hanya diberi menu Gedung + Kamar (tanpa Bed untuk menguji isolasi per-menu).
            ['id' => 1, 'id_user_group' => 1, 'id_modul' => 11, 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 2, 'id_user_group' => 1, 'id_modul' => 18, 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 3, 'id_user_group' => 1, 'id_modul' => 19, 'status' => 0, 'deleted_at' => '0000-00-00 00:00:00'],
            // Perawat memegang menu Kamar + Bed, namun hanya memiliki action options.
            ['id' => 4, 'id_user_group' => 17, 'id_modul' => 18, 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 5, 'id_user_group' => 17, 'id_modul' => 19, 'status' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user')->insert([
            ['id' => 901, 'username' => 'adm.menu.simrs', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 902, 'username' => 'ns.menu.simrs', 'status' => '1', 'is_active' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);
        $legacy->table('tbl_user_privileges')->insert([
            ['id' => 91, 'id_user' => 901, 'id_user_group' => 1, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
            ['id' => 92, 'id_user' => 902, 'id_user_group' => 17, 'status' => 1, 'is_default' => 1, 'deleted_at' => '0000-00-00 00:00:00'],
        ]);

        $simrsAdmin = User::factory()->create([
            'username' => 'adm.menu.simrs',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => Hash::make('secret123'),
        ]);
        $simrsNurse = User::factory()->create([
            'username' => 'ns.menu.simrs',
            'role' => User::ROLE_USER,
            'permissions' => null,
            'password' => Hash::make('secret123'),
        ]);

        $mapper = app(LegacyUserPermissionMapper::class);
        $mapper->syncUser($simrsAdmin);
        $mapper->syncUser($simrsNurse);

        $simrsAdmin->refresh();
        $simrsNurse->refresh();

        $this->assertContains(User::MENU_MASTER_DATA_BUILDINGS, $simrsAdmin->permissions ?? []);
        $this->assertContains(User::MENU_MASTER_DATA_ROOMS, $simrsAdmin->permissions ?? []);
        $this->assertNotContains(User::MENU_MASTER_DATA_BEDS, $simrsAdmin->permissions ?? []);

        $this->actingAs($simrsAdmin)->getJson('/api/v1/master-data/buildings')->assertOk();
        $this->actingAs($simrsAdmin)->getJson('/api/v1/master-data/rooms')->assertOk();
        $this->actingAs($simrsAdmin)->getJson('/api/v1/master-data/beds')->assertForbidden();

        // Pencabutan menu modul kamar pada SIMRS langsung menyinkronkan & memblokir akses admin di sesi berikutnya.
        $legacy->table('tbl_user_access_privileges')->where('id', 2)->update(['status' => 0]);
        $adminToken = (string) $this->loginViaApi('adm.menu.simrs', 'secret123', 'menu-revoke-cap')->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/master-data/rooms', ['Authorization' => 'Bearer '.$adminToken])->assertForbidden();
        $this->getJson('/api/v1/master-data/buildings', ['Authorization' => 'Bearer '.$adminToken])->assertOk();

        // Perawat yang punya menu kamar + bed tetapi hanya memegang options tetap ditolak 403 di CRUD /rooms.
        $this->actingAs($simrsNurse)->getJson('/api/v1/master-data/rooms')->assertForbidden();
        $this->actingAs($simrsNurse)->getJson('/api/v1/lookups/rooms')->assertOk();

        // Operator --approve-local dapat memberikan token menu SIMRS secara eksplisit (dengan normalisasi trailing slash).
        $localReviewUser = User::factory()->create([
            'username' => 'local.kamar.op',
            'role' => User::ROLE_ADMIN,
            'permissions' => [],
            'permission_source' => LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ]);

        $exitCode = Artisan::call('simrs:map-legacy-permissions', [
            '--approve-local' => ['local.kamar.op'],
            '--grant-permissions' => 'master-data.read,menu:masterdata/kamar',
        ]);
        $this->assertSame(0, $exitCode);

        $localReviewUser->refresh();
        $this->assertSame(LegacyUserPermissionMapper::SOURCE_USER_ROLE, $localReviewUser->permission_source);
        $this->assertSame([
            User::PERMISSION_MASTER_DATA_READ,
            User::MENU_MASTER_DATA_ROOMS,
        ], $localReviewUser->permissions);

        $this->actingAs($localReviewUser)->getJson('/api/v1/master-data/rooms')->assertOk();
        $this->actingAs($localReviewUser)->getJson('/api/v1/master-data/buildings')->assertForbidden();
    }
}
