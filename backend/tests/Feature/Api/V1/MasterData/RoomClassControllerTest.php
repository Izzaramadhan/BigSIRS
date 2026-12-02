<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Room;
use App\Models\MasterData\RoomClass;
use App\Models\User;
use App\Support\DeletedMarker;
use App\Support\LegacyAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomClassControllerTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->admin()->create();
    }

    public function test_unauthenticated_user_cannot_access_room_classes(): void
    {
        $this->getJson('/api/v1/master-data/room-classes/options')->assertUnauthorized();
        $this->getJson('/api/v1/master-data/room-classes')->assertUnauthorized();
        $this->postJson('/api/v1/master-data/room-classes', ['name' => 'Kelas I'])->assertUnauthorized();
        $this->getJson('/api/v1/master-data/room-classes/1')->assertUnauthorized();
        $this->putJson('/api/v1/master-data/room-classes/1', ['name' => 'Kelas I'])->assertUnauthorized();
        $this->deleteJson('/api/v1/master-data/room-classes/1')->assertUnauthorized();
    }

    public function test_can_list_room_classes_with_pagination(): void
    {
        RoomClass::factory()->count(15)->create();

        $response = $this->actingAs($this->user)->getJson('/api/v1/master-data/room-classes?per_page=10');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'code',
                        'name',
                        'price',
                        'formatted_price',
                        'description',
                        'aplicare_code',
                        'sirs_code',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
                'links',
            ]);

        $this->assertCount(10, $response->json('data'));
        $this->assertEquals(15, $response->json('meta.total'));
    }

    public function test_can_create_room_class_with_all_fields(): void
    {
        $payload = [
            'code' => 'KLS-03',
            'name' => 'Kelas 3',
            'price' => 150000,
            'description' => 'Kelas perawatan tingkat tiga',
            'aplicare_code' => '03',
            'sirs_code' => '3',
        ];

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/room-classes', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('data.code', 'KLS-03')
            ->assertJsonPath('data.name', 'Kelas 3')
            ->assertJsonPath('data.price', 150000)
            ->assertJsonPath('data.formatted_price', 'Rp150.000')
            ->assertJsonPath('data.description', 'Kelas perawatan tingkat tiga')
            ->assertJsonPath('data.aplicare_code', '03')
            ->assertJsonPath('data.sirs_code', '3');

        $this->assertDatabaseHas('ref_kelas', [
            'kode' => 'KLS-03',
            'nama' => 'Kelas 3',
            'harga' => 150000,
            'kode_aplicares' => '03',
            'kode_sirs' => '3',
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);
    }

    public function test_create_room_class_validates_required_name(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/room-classes', [
            'name' => '',
            'code' => 'KLS-01',
            'price' => 100000,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name'])
            ->assertJsonPath('errors.name.0', 'Nama kelas wajib diisi.');
    }

    public function test_create_room_class_rejects_duplicate_name_case_insensitive(): void
    {
        RoomClass::factory()->create(['name' => 'Kelas VIP']);

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/room-classes', [
            'name' => '   kelas   vip   ',
            'code' => 'KLS-VIP-2',
            'price' => 500000,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name'])
            ->assertJsonPath('errors.name.0', 'Nama kelas sudah digunakan.');
    }

    public function test_create_room_class_validates_required_code(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/room-classes', [
            'name' => 'Kelas Baru',
            'code' => '',
            'price' => 100000,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['code'])
            ->assertJsonPath('errors.code.0', 'Kode kelas wajib diisi.');
    }

    public function test_create_room_class_rejects_duplicate_code_case_insensitive(): void
    {
        RoomClass::factory()->create(['code' => 'VIP']);

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/room-classes', [
            'name' => 'Kelas Baru',
            'code' => '  vip  ',
            'price' => 500000,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['code'])
            ->assertJsonPath('errors.code.0', 'Kode kelas sudah digunakan.');
    }

    public function test_create_room_class_validates_required_price(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/room-classes', [
            'name' => 'Kelas Baru',
            'code' => 'KL-BR',
            'price' => '',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['price'])
            ->assertJsonPath('errors.price.0', 'Harga kelas wajib diisi.');
    }

    public function test_create_room_class_validates_price_must_be_numeric(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/room-classes', [
            'name' => 'Kelas Baru',
            'code' => 'KL-BR',
            'price' => 'gratis',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['price'])
            ->assertJsonPath('errors.price.0', 'Harga kelas harus berupa angka.');
    }

    public function test_create_room_class_validates_price_cannot_be_negative(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/room-classes', [
            'name' => 'Kelas Baru',
            'code' => 'KL-BR',
            'price' => -50000,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['price'])
            ->assertJsonPath('errors.price.0', 'Harga kelas tidak boleh bernilai negatif.');
    }

    public function test_aplicare_code_and_sirs_code_are_optional(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/room-classes', [
            'name' => 'Kelas Tanpa Kode',
            'code' => 'KL-TK',
            'price' => 100000,
            'aplicare_code' => null,
            'sirs_code' => null,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.aplicare_code', null)
            ->assertJsonPath('data.sirs_code', null);

        $this->assertDatabaseHas('ref_kelas', [
            'kode' => 'KL-TK',
            'kode_aplicares' => null,
            'kode_sirs' => null,
        ]);
    }

    public function test_can_update_room_class(): void
    {
        $roomClass = RoomClass::factory()->create([
            'code' => 'KL-LAMA',
            'name' => 'Kelas Lama',
            'price' => 100000,
            'aplicare_code' => '01',
            'sirs_code' => '1',
        ]);

        $response = $this->actingAs($this->user)->putJson("/api/v1/master-data/room-classes/{$roomClass->id}", [
            'code' => 'KL-BARU',
            'name' => 'Kelas Diperbarui',
            'price' => 250000,
            'description' => 'Deskripsi update',
            'aplicare_code' => '02',
            'sirs_code' => '2',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.code', 'KL-BARU')
            ->assertJsonPath('data.name', 'Kelas Diperbarui')
            ->assertJsonPath('data.price', 250000)
            ->assertJsonPath('data.formatted_price', 'Rp250.000')
            ->assertJsonPath('data.description', 'Deskripsi update')
            ->assertJsonPath('data.aplicare_code', '02')
            ->assertJsonPath('data.sirs_code', '2');

        $this->assertDatabaseHas('ref_kelas', [
            'id' => $roomClass->id,
            'kode' => 'KL-BARU',
            'nama' => 'Kelas Diperbarui',
            'harga' => 250000,
            'kode_aplicares' => '02',
            'kode_sirs' => '2',
        ]);
    }

    public function test_update_room_class_unique_validation_ignores_self(): void
    {
        $roomClass = RoomClass::factory()->create([
            'code' => 'VIP',
            'name' => 'VIP',
            'price' => 500000,
        ]);

        $response = $this->actingAs($this->user)->putJson("/api/v1/master-data/room-classes/{$roomClass->id}", [
            'code' => 'VIP',
            'name' => 'VIP',
            'price' => 550000,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.price', 550000);
    }

    public function test_cannot_delete_room_class_used_by_room(): void
    {
        $roomClass = RoomClass::factory()->create();
        Room::factory()->create(['room_class_id' => $roomClass->id]);

        $response = $this->actingAs($this->user)->deleteJson("/api/v1/master-data/room-classes/{$roomClass->id}");

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Data kelas tidak dapat dihapus karena masih digunakan oleh data kamar.');

        $this->assertDatabaseHas('ref_kelas', [
            'id' => $roomClass->id,
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);
    }

    public function test_can_delete_unused_room_class(): void
    {
        $roomClass = RoomClass::factory()->create();

        $response = $this->actingAs($this->user)->deleteJson("/api/v1/master-data/room-classes/{$roomClass->id}");

        $response->assertNoContent();
        $this->assertDatabaseHas('ref_kelas', [
            'id' => $roomClass->id,
            'status' => ActiveFlag::Inactive->value,
        ]);
        $this->assertNull(RoomClass::query()->find($roomClass->id));
    }

    public function test_soft_deleted_room_class_does_not_appear_in_index(): void
    {
        $active = RoomClass::factory()->create(['name' => 'Kelas Aktif']);
        $deleted = RoomClass::factory()->create(['name' => 'Kelas Dihapus']);
        $deleted->delete();

        $response = $this->actingAs($this->user)->getJson('/api/v1/master-data/room-classes');

        $response->assertOk();
        $names = collect($response->json('data'))->pluck('name')->all();

        $this->assertContains('Kelas Aktif', $names);
        $this->assertNotContains('Kelas Dihapus', $names);
    }

    public function test_can_get_room_class_options(): void
    {
        RoomClass::factory()->create(['name' => 'VIP', 'code' => 'KLS-VIP', 'price' => 500000]);
        RoomClass::factory()->create(['name' => 'ICU', 'code' => 'KLS-ICU', 'price' => 750000]);
        $kelas1 = RoomClass::factory()->create(['name' => 'Kelas 1', 'code' => 'KL1', 'price' => 150000]);
        $deleted = RoomClass::factory()->create(['name' => 'Kelas Lama', 'code' => 'KL-OLD']);
        $deleted->delete();

        // Search kosong mengembalikan semua data aktif terurut ascending berdasarkan nama
        $response = $this->actingAs($this->user)->getJson('/api/v1/master-data/room-classes/options?search=');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'code', 'name', 'price', 'formatted_price'],
                ],
            ])
            ->assertJsonCount(3, 'data');

        $names = collect($response->json('data'))->pluck('name')->toArray();
        $this->assertSame(['ICU', 'Kelas 1', 'VIP'], $names);
        $this->assertNotContains('Kelas Lama', $names);

        $kelas1Option = collect($response->json('data'))->firstWhere('id', $kelas1->id);
        $this->assertSame('KL1', $kelas1Option['code']);
        $this->assertSame(150000, $kelas1Option['price']);
        $this->assertSame('Rp150.000', $kelas1Option['formatted_price']);

        // Search sebagian nama
        $resByName = $this->actingAs($this->user)->getJson('/api/v1/master-data/room-classes/options?search=kelas');
        $resByName->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame($kelas1->id, $resByName->json('data.0.id'));

        // Search berdasarkan kode
        $resByCode = $this->actingAs($this->user)->getJson('/api/v1/master-data/room-classes/options?search=KLS-VIP');
        $resByCode->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame('VIP', $resByCode->json('data.0.name'));

        // Search tanpa hasil dan karakter khusus aman
        $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/room-classes/options?search=TidakAda')
            ->assertOk()
            ->assertExactJson(['data' => []]);

        $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/room-classes/options?search='.urlencode("%' OR 1=1 --"))
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_room_class_options_supports_legacy_mode(): void
    {
        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        LegacyAccess::clearCache();

        $legacy = DB::connection('legacy');
        $legacy->statement('CREATE TABLE ref_gedung (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NULL, deskripsi TEXT NULL, status CHAR(1) DEFAULT "1", id_user INTEGER NULL, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE ref_lantai (id INTEGER PRIMARY KEY AUTOINCREMENT, id_gedung INTEGER NULL, nama VARCHAR(100) NULL, deskripsi TEXT NULL, status CHAR(1) DEFAULT "1", id_user INTEGER NULL, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE ref_bangsal (id INTEGER PRIMARY KEY AUTOINCREMENT, id_lantai INTEGER NULL, kode VARCHAR(10) NULL, nama VARCHAR(100) NULL, deskripsi TEXT NULL, status CHAR(1) DEFAULT "1", id_user INTEGER NULL, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL)');
        $legacy->statement('
            CREATE TABLE ref_kelas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nama VARCHAR(50) NULL,
                kode VARCHAR(10) NULL,
                harga REAL DEFAULT 0,
                deskripsi VARCHAR(50) NULL,
                kode_aplicares VARCHAR(5) NULL,
                kode_sirs VARCHAR(100) NULL,
                status CHAR(1) DEFAULT "1",
                id_user INTEGER NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL
            )
        ');
        $legacy->statement('CREATE TABLE ref_kamar (id INTEGER PRIMARY KEY AUTOINCREMENT, kode VARCHAR(10) NULL, id_bangsal INTEGER NULL, id_kelas INTEGER NULL, nama VARCHAR(100) NULL, deskripsi TEXT NULL, status CHAR(1) DEFAULT "1", id_user INTEGER NULL, status_update_aplicares SMALLINT DEFAULT 0, total_bed INTEGER NULL, total_bed_terpakai INTEGER NULL, total_bed_kosong INTEGER NULL, status_update_sirs SMALLINT DEFAULT 0, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL)');
        $legacy->statement('CREATE TABLE ref_bed (id INTEGER PRIMARY KEY AUTOINCREMENT, id_kamar INTEGER NULL, nama VARCHAR(100) NULL, deskripsi TEXT NULL, tersedia VARCHAR(20) DEFAULT "kosong", status CHAR(1) DEFAULT "1", id_user INTEGER NULL, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL)');

        $legacy->table('ref_kelas')->insert([
            ['nama' => 'VIP', 'kode' => 'K-VIP', 'harga' => 450000, 'deleted_at' => null],
            ['nama' => 'Kelas 1', 'kode' => 'K-01', 'harga' => 150000, 'deleted_at' => null],
            ['nama' => 'Arsip', 'kode' => 'K-OLD', 'harga' => 50000, 'deleted_at' => '2026-01-01 00:00:00'],
        ]);

        try {
            $res = $this->actingAs($this->user)->getJson('/api/v1/master-data/room-classes/options');
            $res->assertOk()
                ->assertJsonCount(2, 'data')
                ->assertJsonStructure([
                    'data' => [
                        '*' => ['id', 'code', 'name', 'price', 'formatted_price'],
                    ],
                ]);

            $this->assertSame(['Kelas 1', 'VIP'], collect($res->json('data'))->pluck('name')->toArray());

            $resCode = $this->actingAs($this->user)->getJson('/api/v1/master-data/room-classes/options?search=K-01');
            $resCode->assertOk()->assertJsonCount(1, 'data');
            $this->assertSame('Rp150.000', $resCode->json('data.0.formatted_price'));
        } finally {
            foreach (['ref_bed', 'ref_kamar', 'ref_kelas', 'ref_bangsal', 'ref_lantai', 'ref_gedung'] as $table) {
                $legacy->statement("DROP TABLE IF EXISTS {$table}");
            }
            LegacyAccess::clearCache();
        }
    }

    public function test_search_can_find_room_class_by_name_code_or_external_codes(): void
    {
        $class = RoomClass::factory()->create([
            'name' => 'Super Executive Room',
            'code' => 'KLS-EXEC',
            'price' => 1200000,
            'aplicare_code' => 'APL99',
            'sirs_code' => 'SRS-88',
        ]);

        // Search by name
        $resName = $this->actingAs($this->user)->getJson('/api/v1/master-data/room-classes?search=Executive');
        $resName->assertOk()->assertJsonCount(1, 'data');
        $this->assertEquals($class->id, $resName->json('data.0.id'));

        // Search by code
        $resCode = $this->actingAs($this->user)->getJson('/api/v1/master-data/room-classes?search=KLS-EXEC');
        $resCode->assertOk()->assertJsonCount(1, 'data');
        $this->assertEquals($class->id, $resCode->json('data.0.id'));

        // Search by aplicare_code
        $resApl = $this->actingAs($this->user)->getJson('/api/v1/master-data/room-classes?search=APL99');
        $resApl->assertOk()->assertJsonCount(1, 'data');
        $this->assertEquals($class->id, $resApl->json('data.0.id'));

        // Search by sirs_code
        $resSirs = $this->actingAs($this->user)->getJson('/api/v1/master-data/room-classes?search=SRS-88');
        $resSirs->assertOk()->assertJsonCount(1, 'data');
        $this->assertEquals($class->id, $resSirs->json('data.0.id'));
    }
}
