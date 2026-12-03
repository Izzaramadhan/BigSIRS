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
use App\Support\LegacyAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomControllerTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->admin()->create();
    }

    protected function tearDown(): void
    {
        DB::purge('legacy');
        LegacyAccess::clearCache();
        parent::tearDown();
    }

    public function test_unauthenticated_user_cannot_access_rooms(): void
    {
        $this->getJson('/api/v1/master-data/rooms')->assertUnauthorized();
        $this->postJson('/api/v1/master-data/rooms', ['name' => 'Kamar 1', 'code' => 'KMR-01'])->assertUnauthorized();
        $this->getJson('/api/v1/master-data/rooms/1')->assertUnauthorized();
        $this->putJson('/api/v1/master-data/rooms/1', ['name' => 'Kamar 1', 'code' => 'KMR-01'])->assertUnauthorized();
        $this->deleteJson('/api/v1/master-data/rooms/1')->assertUnauthorized();
    }

    public function test_can_list_rooms_with_pagination_and_eager_loaded_ward_floor_building_and_room_class(): void
    {
        $building = Building::factory()->create(['name' => 'RUANG BUGENVILLE']);
        $floor = Floor::factory()->create(['building_id' => $building->id, 'name' => 'Lantai 2']);
        $ward = Ward::factory()->create(['floor_id' => $floor->id, 'name' => 'Bangsal Maternal Perinatal']);
        $roomClass = RoomClass::factory()->create(['name' => 'Kelas II', 'code' => 'KLS-02']);
        Room::factory()->count(15)->create(['ward_id' => $ward->id, 'room_class_id' => $roomClass->id]);

        $response = $this->actingAs($this->user)->getJson('/api/v1/master-data/rooms?per_page=10');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'ward_id',
                        'ward' => [
                            'id',
                            'name',
                            'floor' => [
                                'id',
                                'name',
                                'building' => [
                                    'id',
                                    'name',
                                ],
                            ],
                        ],
                        'ward_display_name',
                        'code',
                        'name',
                        'room_class_id',
                        'room_class' => [
                            'id',
                            'code',
                            'name',
                        ],
                        'class_id',
                        'class',
                        'description',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
                'links',
            ]);

        $this->assertCount(10, $response->json('data'));
        $this->assertEquals(15, $response->json('meta.total'));
        $this->assertEquals('Bangsal Maternal Perinatal', $response->json('data.0.ward.name'));
        $this->assertEquals('Lantai 2', $response->json('data.0.ward.floor.name'));
        $this->assertEquals('RUANG BUGENVILLE', $response->json('data.0.ward.floor.building.name'));
        $this->assertEquals(
            'Bangsal Maternal Perinatal (Lantai 2 - RUANG BUGENVILLE)',
            $response->json('data.0.ward_display_name')
        );
        $this->assertEquals('Kelas II', $response->json('data.0.room_class.name'));
        $this->assertEquals('KLS-02', $response->json('data.0.room_class.code'));
    }

    public function test_can_search_rooms_by_code(): void
    {
        $ward = Ward::factory()->create();
        Room::factory()->create(['ward_id' => $ward->id, 'code' => 'KMR-VIP-01', 'name' => 'Kamar VIP 1']);
        Room::factory()->create(['ward_id' => $ward->id, 'code' => 'KMR-REG-01', 'name' => 'Kamar Reguler 1']);

        $response = $this->actingAs($this->user)->getJson('/api/v1/master-data/rooms?search=VIP');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'KMR-VIP-01');
    }

    public function test_can_search_rooms_by_name(): void
    {
        $ward = Ward::factory()->create();
        Room::factory()->create(['ward_id' => $ward->id, 'code' => 'KMR-01', 'name' => 'Kamar Mawar 1']);
        Room::factory()->create(['ward_id' => $ward->id, 'code' => 'KMR-02', 'name' => 'Kamar Melati 1']);

        $response = $this->actingAs($this->user)->getJson('/api/v1/master-data/rooms?search=Melati');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Kamar Melati 1');
    }

    public function test_can_search_rooms_by_class_name(): void
    {
        $ward = Ward::factory()->create();
        $classVIP = RoomClass::factory()->create(['name' => 'Kelas VIP Khusus']);
        $classReg = RoomClass::factory()->create(['name' => 'Kelas Reguler']);

        Room::factory()->create(['ward_id' => $ward->id, 'name' => 'Kamar A', 'room_class_id' => $classVIP->id]);
        Room::factory()->create(['ward_id' => $ward->id, 'name' => 'Kamar B', 'room_class_id' => $classReg->id]);

        $response = $this->actingAs($this->user)->getJson('/api/v1/master-data/rooms?search=VIP Khusus');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Kamar A')
            ->assertJsonPath('data.0.room_class.name', 'Kelas VIP Khusus');
    }

    public function test_can_search_rooms_by_ward_name(): void
    {
        $wardA = Ward::factory()->create(['name' => 'Bangsal Anggrek']);
        $wardB = Ward::factory()->create(['name' => 'Bangsal Melati']);

        Room::factory()->create(['ward_id' => $wardA->id, 'code' => 'KMR-01', 'name' => 'Kamar 1']);
        Room::factory()->create(['ward_id' => $wardB->id, 'code' => 'KMR-02', 'name' => 'Kamar 2']);

        $response = $this->actingAs($this->user)->getJson('/api/v1/master-data/rooms?search=Anggrek');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ward.name', 'Bangsal Anggrek');
    }

    public function test_can_filter_rooms_by_ward_id(): void
    {
        $wardA = Ward::factory()->create();
        $wardB = Ward::factory()->create();

        Room::factory()->count(3)->create(['ward_id' => $wardA->id]);
        Room::factory()->count(2)->create(['ward_id' => $wardB->id]);

        $response = $this->actingAs($this->user)->getJson("/api/v1/master-data/rooms?ward_id={$wardA->id}");

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_can_show_room_with_relations(): void
    {
        $building = Building::factory()->create(['name' => 'Gedung Utama']);
        $floor = Floor::factory()->create(['building_id' => $building->id, 'name' => 'Lantai 1']);
        $ward = Ward::factory()->create(['floor_id' => $floor->id, 'name' => 'Bangsal Anak']);
        $roomClass = RoomClass::factory()->create(['name' => 'Kelas I', 'code' => 'KLS-01']);
        $room = Room::factory()->create([
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-001',
            'name' => 'Kamar Anak 1',
            'description' => 'Kamar perawatan anak',
        ]);

        $response = $this->actingAs($this->user)->getJson("/api/v1/master-data/rooms/{$room->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $room->id)
            ->assertJsonPath('data.ward_id', $ward->id)
            ->assertJsonPath('data.code', 'KMR-001')
            ->assertJsonPath('data.name', 'Kamar Anak 1')
            ->assertJsonPath('data.room_class_id', $roomClass->id)
            ->assertJsonPath('data.room_class.name', 'Kelas I')
            ->assertJsonPath('data.ward.name', 'Bangsal Anak')
            ->assertJsonPath('data.ward.floor.name', 'Lantai 1')
            ->assertJsonPath('data.ward.floor.building.name', 'Gedung Utama')
            ->assertJsonPath('data.ward_display_name', 'Bangsal Anak (Lantai 1 - Gedung Utama)');
    }

    public function test_can_create_room_with_room_class(): void
    {
        $building = Building::factory()->create(['name' => 'RUANG BUGENVILLE']);
        $floor = Floor::factory()->create(['building_id' => $building->id, 'name' => 'Lantai 2']);
        $ward = Ward::factory()->create(['floor_id' => $floor->id, 'name' => 'Bangsal Maternal Perinatal']);
        $roomClass = RoomClass::factory()->create(['name' => 'Kelas II', 'code' => 'KLS-02']);

        $payload = [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-001',
            'name' => 'Kamar Melati 1',
            'description' => 'Kamar perawatan maternal',
        ];

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('data.ward_id', $ward->id)
            ->assertJsonPath('data.code', 'KMR-001')
            ->assertJsonPath('data.name', 'Kamar Melati 1')
            ->assertJsonPath('data.room_class_id', $roomClass->id)
            ->assertJsonPath('data.room_class.name', 'Kelas II')
            ->assertJsonPath('data.ward.name', 'Bangsal Maternal Perinatal')
            ->assertJsonPath('data.ward.floor.name', 'Lantai 2')
            ->assertJsonPath('data.ward.floor.building.name', 'RUANG BUGENVILLE')
            ->assertJsonPath('data.ward_display_name', 'Bangsal Maternal Perinatal (Lantai 2 - RUANG BUGENVILLE)')
            ->assertJsonPath('data.description', 'Kamar perawatan maternal');

        $this->assertDatabaseHas('ref_kamar', [
            'id_bangsal' => $ward->id,
            'id_kelas' => $roomClass->id,
            'kode' => 'KMR-001',
            'nama' => 'Kamar Melati 1',
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);
    }

    public function test_create_room_trims_excessive_whitespace(): void
    {
        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();

        $payload = [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => '   KMR - 002   ',
            'name' => '   Kamar    Mawar   1   ',
            'description' => '   Deskripsi kamar   ',
        ];

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('data.code', 'KMR - 002')
            ->assertJsonPath('data.name', 'Kamar Mawar 1')
            ->assertJsonPath('data.description', 'Deskripsi kamar');

        $this->assertDatabaseHas('ref_kamar', [
            'id_bangsal' => $ward->id,
            'id_kelas' => $roomClass->id,
            'kode' => 'KMR - 002',
            'nama' => 'Kamar Mawar 1',
        ]);
    }

    public function test_validation_ward_id_is_required_to_create_room(): void
    {
        $roomClass = RoomClass::factory()->create();

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-001',
            'name' => 'Kamar 1',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['ward_id']);
    }

    public function test_validation_room_class_id_is_required_to_create_room(): void
    {
        $ward = Ward::factory()->create();

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'code' => 'KMR-001',
            'name' => 'Kamar 1',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['room_class_id'])
            ->assertJsonPath('errors.room_class_id.0', 'Kelas wajib dipilih.');
    }

    public function test_validation_room_class_id_must_exist_and_not_be_soft_deleted(): void
    {
        $ward = Ward::factory()->create();

        // Non-existent class ID
        $resNotFound = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => 999999,
            'code' => 'KMR-001',
            'name' => 'Kamar 1',
        ]);

        $resNotFound->assertStatus(422)
            ->assertJsonValidationErrors(['room_class_id'])
            ->assertJsonPath('errors.room_class_id.0', 'Kelas yang dipilih tidak valid.');

        // Soft deleted class
        $softDeletedClass = RoomClass::factory()->create();
        $softDeletedClass->delete();

        $resDeleted = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $softDeletedClass->id,
            'code' => 'KMR-001',
            'name' => 'Kamar 1',
        ]);

        $resDeleted->assertStatus(422)
            ->assertJsonValidationErrors(['room_class_id'])
            ->assertJsonPath('errors.room_class_id.0', 'Kelas yang dipilih tidak valid.');
    }

    public function test_validation_ward_id_must_exist_and_not_be_soft_deleted(): void
    {
        $roomClass = RoomClass::factory()->create();

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => 999999,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-001',
            'name' => 'Kamar 1',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['ward_id']);

        $softDeletedWard = Ward::factory()->create();
        $softDeletedWard->delete();

        $responseDeleted = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $softDeletedWard->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-001',
            'name' => 'Kamar 1',
        ]);

        $responseDeleted->assertStatus(422)
            ->assertJsonValidationErrors(['ward_id']);
    }

    public function test_validation_ward_must_have_valid_floor_and_building(): void
    {
        $building = Building::factory()->create();
        $floor = Floor::factory()->create(['building_id' => $building->id]);
        $ward = Ward::factory()->create(['floor_id' => $floor->id]);
        $roomClass = RoomClass::factory()->create();
        $floor->delete(); // Soft delete floor

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-001',
            'name' => 'Kamar 1',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['ward_id'])
            ->assertJsonPath('errors.ward_id.0', 'Bangsal yang dipilih harus memiliki relasi Lantai dan Gedung yang valid.');
    }

    public function test_validation_code_is_optional_and_unique_when_present(): void
    {
        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();
        Room::factory()->create(['ward_id' => $ward->id, 'room_class_id' => $roomClass->id, 'code' => 'KMR-EX01']);

        // Blank code normalizes to null and does not fail validation
        $resEmpty = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => '   ',
            'name' => 'Kamar Tanpa Kode 1',
        ]);
        $resEmpty->assertCreated()->assertJsonPath('data.code', null);

        // Multiple rooms without code are allowed
        $resOmitted = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'name' => 'Kamar Tanpa Kode 2',
        ]);
        $resOmitted->assertCreated()->assertJsonPath('data.code', null);

        // Duplicate non-empty code still fails validation
        $resDup = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-EX01',
            'name' => 'Kamar Lain',
        ]);
        $resDup->assertStatus(422)->assertJsonValidationErrors(['code']);
    }

    public function test_validation_name_is_required_and_unique_per_ward(): void
    {
        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();
        Room::factory()->create(['ward_id' => $ward->id, 'room_class_id' => $roomClass->id, 'code' => 'KMR-01', 'name' => 'Kamar Mawar']);

        // Empty name
        $resEmpty = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-02',
            'name' => '',
        ]);
        $resEmpty->assertStatus(422)->assertJsonValidationErrors(['name']);

        // Duplicate name in same ward
        $resDup = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-02',
            'name' => 'Kamar Mawar',
        ]);
        $resDup->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_can_create_second_room_with_same_name_in_different_ward(): void
    {
        $wardA = Ward::factory()->create();
        $wardB = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();

        Room::factory()->create(['ward_id' => $wardA->id, 'room_class_id' => $roomClass->id, 'code' => 'KMR-A-01', 'name' => 'Kamar 1']);

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $wardB->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-B-01',
            'name' => 'Kamar 1',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.ward_id', $wardB->id)
            ->assertJsonPath('data.name', 'Kamar 1');

        $this->assertDatabaseHas('ref_kamar', [
            'id_bangsal' => $wardB->id,
            'id_kelas' => $roomClass->id,
            'kode' => 'KMR-B-01',
            'nama' => 'Kamar 1',
        ]);
    }

    public function test_can_create_room_with_same_name_or_code_as_soft_deleted_room(): void
    {
        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();
        $deletedRoom = Room::factory()->create([
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-DEL-01',
            'name' => 'Kamar Terhapus',
        ]);
        $deletedRoom->delete();

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-DEL-01',
            'name' => 'Kamar Terhapus',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.code', 'KMR-DEL-01')
            ->assertJsonPath('data.name', 'Kamar Terhapus');
    }

    public function test_can_update_room(): void
    {
        $wardA = Ward::factory()->create();
        $wardB = Ward::factory()->create();
        $classA = RoomClass::factory()->create(['name' => 'Kelas I']);
        $classB = RoomClass::factory()->create(['name' => 'Kelas II']);
        $room = Room::factory()->create([
            'ward_id' => $wardA->id,
            'room_class_id' => $classA->id,
            'code' => 'KMR-AWAL',
            'name' => 'Kamar Awal',
            'description' => 'Awal',
        ]);

        $payload = [
            'ward_id' => $wardB->id,
            'room_class_id' => $classB->id,
            'code' => 'KMR-BARU',
            'name' => 'Kamar Baru',
            'description' => 'Deskripsi Baru',
        ];

        $response = $this->actingAs($this->user)->putJson("/api/v1/master-data/rooms/{$room->id}", $payload);

        $response->assertOk()
            ->assertJsonPath('data.id', $room->id)
            ->assertJsonPath('data.ward_id', $wardB->id)
            ->assertJsonPath('data.room_class_id', $classB->id)
            ->assertJsonPath('data.room_class.name', 'Kelas II')
            ->assertJsonPath('data.code', 'KMR-BARU')
            ->assertJsonPath('data.name', 'Kamar Baru')
            ->assertJsonPath('data.description', 'Deskripsi Baru');

        $this->assertDatabaseHas('ref_kamar', [
            'id' => $room->id,
            'id_bangsal' => $wardB->id,
            'id_kelas' => $classB->id,
            'kode' => 'KMR-BARU',
            'nama' => 'Kamar Baru',
            'deskripsi' => 'Deskripsi Baru',
        ]);
    }

    public function test_can_update_room_keeping_same_name_and_code(): void
    {
        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();
        $room = Room::factory()->create([
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-TETAP',
            'name' => 'Kamar Tetap',
            'description' => 'Awal',
        ]);

        $response = $this->actingAs($this->user)->putJson("/api/v1/master-data/rooms/{$room->id}", [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-TETAP',
            'name' => 'Kamar Tetap',
            'description' => 'Deskripsi Diperbarui',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.code', 'KMR-TETAP')
            ->assertJsonPath('data.name', 'Kamar Tetap')
            ->assertJsonPath('data.description', 'Deskripsi Diperbarui');
    }

    public function test_validation_prevents_duplicate_code_or_name_on_update(): void
    {
        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();
        Room::factory()->create(['ward_id' => $ward->id, 'room_class_id' => $roomClass->id, 'code' => 'KMR-01', 'name' => 'Kamar 1']);
        $roomB = Room::factory()->create(['ward_id' => $ward->id, 'room_class_id' => $roomClass->id, 'code' => 'KMR-02', 'name' => 'Kamar 2']);

        // Update with duplicate code
        $resCode = $this->actingAs($this->user)->putJson("/api/v1/master-data/rooms/{$roomB->id}", [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-01',
            'name' => 'Kamar 2',
        ]);
        $resCode->assertStatus(422)->assertJsonValidationErrors(['code']);

        // Update with duplicate name in same ward
        $resName = $this->actingAs($this->user)->putJson("/api/v1/master-data/rooms/{$roomB->id}", [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-02',
            'name' => 'Kamar 1',
        ]);
        $resName->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_can_delete_room_using_soft_delete(): void
    {
        $room = Room::factory()->create(['name' => 'Kamar Hapus']);

        $response = $this->actingAs($this->user)->deleteJson("/api/v1/master-data/rooms/{$room->id}");

        $response->assertNoContent();

        $this->assertDatabaseHas('ref_kamar', [
            'id' => $room->id,
            'nama' => 'Kamar Hapus',
            'status' => ActiveFlag::Inactive->value,
        ]);

        $rawRow = DB::table('ref_kamar')->where('id', $room->id)->first();
        $this->assertNotNull($rawRow);
        $this->assertNotSame(DeletedMarker::ACTIVE_DATETIME, $rawRow->deleted_at);
        $this->assertNull(Room::query()->find($room->id));

        // Soft deleted rooms do not appear in index listing
        $listResponse = $this->actingAs($this->user)->getJson('/api/v1/master-data/rooms');
        $listResponse->assertOk()
            ->assertJsonMissing(['name' => 'Kamar Hapus']);
    }

    public function test_ward_deletion_is_prevented_if_has_rooms(): void
    {
        $ward = Ward::factory()->create(['name' => 'Bangsal Ada Kamar']);
        Room::factory()->create(['ward_id' => $ward->id, 'name' => 'Kamar 1']);

        $response = $this->actingAs($this->user)->deleteJson("/api/v1/master-data/wards/{$ward->id}");

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Bangsal tidak dapat dihapus karena masih digunakan oleh data kamar.');

        $this->assertDatabaseHas('ref_bangsal', [
            'id' => $ward->id,
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);
    }

    public function test_legacy_room_without_class_does_not_break_api(): void
    {
        $ward = Ward::factory()->create();
        // Room with null room_class_id (simulating legacy data prior to class mapping)
        $room = Room::factory()->create(['ward_id' => $ward->id, 'room_class_id' => null, 'class_id' => null]);

        $response = $this->actingAs($this->user)->getJson("/api/v1/master-data/rooms/{$room->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $room->id)
            ->assertJsonPath('data.room_class', null)
            ->assertJsonPath('data.room_class_id', null);
    }

    public function test_unauthorized_and_read_only_users_cannot_mutate_rooms(): void
    {
        $room = Room::factory()->create();
        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();

        $plainUser = User::factory()->create();
        $this->actingAs($plainUser)->getJson('/api/v1/master-data/rooms')->assertForbidden();
        $this->actingAs($plainUser)->getJson("/api/v1/master-data/rooms/{$room->id}")->assertForbidden();
        $this->actingAs($plainUser)->postJson('/api/v1/master-data/rooms', [])->assertForbidden();
        $this->actingAs($plainUser)->putJson("/api/v1/master-data/rooms/{$room->id}", [])->assertForbidden();
        $this->actingAs($plainUser)->deleteJson("/api/v1/master-data/rooms/{$room->id}")->assertForbidden();

        $reader = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_READ,
            User::MENU_MASTER_DATA_ROOMS,
        ])->create();
        $this->actingAs($reader)->getJson('/api/v1/master-data/rooms')->assertOk();
        $this->actingAs($reader)->getJson("/api/v1/master-data/rooms/{$room->id}")->assertOk();
        $this->actingAs($reader)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-99',
            'name' => 'Kamar Baca Saja',
        ])->assertForbidden();
        $this->actingAs($reader)->putJson("/api/v1/master-data/rooms/{$room->id}", [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-99',
            'name' => 'Kamar Baca Saja',
        ])->assertForbidden();
        $this->actingAs($reader)->deleteJson("/api/v1/master-data/rooms/{$room->id}")->assertForbidden();
    }

    public function test_validation_rejects_code_over_10_chars_and_name_over_100_chars_and_accepts_bounds(): void
    {
        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();

        $invalid = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => str_repeat('K', 11),
            'name' => str_repeat('N', 101),
        ]);

        $invalid->assertStatus(422)
            ->assertJsonValidationErrors(['code', 'name'])
            ->assertJsonPath('errors.code.0', 'Kode kamar maksimal 10 karakter.')
            ->assertJsonPath('errors.name.0', 'Nama kamar maksimal 100 karakter.');

        $validMax = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-123456',
            'name' => str_repeat('N', 100),
        ]);

        $validMax->assertStatus(201)
            ->assertJsonPath('data.code', 'KMR-123456');

        $roomId = (int) $validMax->json('data.id');
        $invalidUpdate = $this->actingAs($this->user)->putJson("/api/v1/master-data/rooms/{$roomId}", [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-1234567',
            'name' => str_repeat('M', 101),
        ]);

        $invalidUpdate->assertStatus(422)
            ->assertJsonValidationErrors(['code', 'name']);
    }

    public function test_class_id_fallback_works_and_prioritizes_room_class_id(): void
    {
        $ward = Ward::factory()->create();
        $classPrimary = RoomClass::factory()->create(['name' => 'Kelas Utama']);
        $classFallback = RoomClass::factory()->create(['name' => 'Kelas Cadangan']);

        $resFallback = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'class_id' => $classFallback->id,
            'code' => 'KMR-FB-01',
            'name' => 'Kamar Fallback',
        ]);

        $resFallback->assertStatus(201)
            ->assertJsonPath('data.room_class_id', $classFallback->id);

        $resPriority = $this->actingAs($this->user)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $classPrimary->id,
            'class_id' => $classFallback->id,
            'code' => 'KMR-PR-01',
            'name' => 'Kamar Prioritas',
        ]);

        $resPriority->assertStatus(201)
            ->assertJsonPath('data.room_class_id', $classPrimary->id)
            ->assertJsonPath('data.room_class.name', 'Kelas Utama');
    }

    public function test_create_update_and_delete_record_legacy_editor_id_user_when_tbl_user_exists(): void
    {
        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        LegacyAccess::clearCache();

        DB::connection('legacy')->statement('
            CREATE TABLE tbl_user (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username VARCHAR(50) NULL,
                deleted_at DATETIME NULL
            )
        ');
        DB::connection('legacy')->table('tbl_user')->insert([
            'id' => 103,
            'username' => 'petugas.kamar',
            'deleted_at' => '0000-00-00 00:00:00',
        ]);

        $mappedUser = User::factory()->admin()->create(['username' => 'petugas.kamar']);
        $unmappedUser = User::factory()->admin()->create(['username' => 'tidak.terdaftar']);

        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();

        $this->actingAs($unmappedUser)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-403',
            'name' => 'Kamar Ditolak',
        ])->assertForbidden();

        $created = $this->actingAs($mappedUser)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-103',
            'name' => 'Kamar Petugas',
        ]);
        $created->assertStatus(201);
        $roomId = (int) $created->json('data.id');

        $this->assertDatabaseHas('ref_kamar', [
            'id' => $roomId,
            'id_user' => 103,
        ]);

        DB::connection('legacy')->table('tbl_user')->insert([
            'id' => 155,
            'username' => 'editor.baru',
            'deleted_at' => '0000-00-00 00:00:00',
        ]);
        $secondEditor = User::factory()->admin()->create(['username' => 'editor.baru']);

        $this->actingAs($secondEditor)->putJson("/api/v1/master-data/rooms/{$roomId}", [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-103',
            'name' => 'Kamar Petugas Revisi',
        ])->assertOk();

        $this->assertDatabaseHas('ref_kamar', [
            'id' => $roomId,
            'id_user' => 155,
        ]);

        $this->actingAs($mappedUser)->deleteJson("/api/v1/master-data/rooms/{$roomId}")->assertNoContent();
        $this->assertDatabaseHas('ref_kamar', [
            'id' => $roomId,
            'id_user' => 103,
            'status' => ActiveFlag::Inactive->value,
        ]);
    }

    public function test_update_room_preserves_bpjs_aplicares_and_sirs_sync_flags(): void
    {
        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();
        $room = Room::factory()->create([
            'id_bangsal' => $ward->id,
            'id_kelas' => $roomClass->id,
            'kode' => 'KMR-SIRS1',
            'nama' => 'Kamar SIRS Awal',
            'status_update_aplicares' => 1,
            'status_update_sirs' => 1,
            'total_bed' => 12,
            'total_bed_terpakai' => 4,
            'total_bed_kosong' => 8,
        ]);

        $response = $this->actingAs($this->user)->putJson("/api/v1/master-data/rooms/{$room->id}", [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'code' => 'KMR-SIRS2',
            'name' => 'Kamar SIRS Ubah',
            'description' => 'Update biasa',
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('ref_kamar', [
            'id' => $room->id,
            'kode' => 'KMR-SIRS2',
            'nama' => 'Kamar SIRS Ubah',
            'status' => ActiveFlag::Active->value,
            'status_update_aplicares' => 1,
            'status_update_sirs' => 1,
            'total_bed' => 12,
            'total_bed_terpakai' => 4,
            'total_bed_kosong' => 8,
        ]);
    }

    public function test_delete_room_is_blocked_with_422_when_active_bed_exists_and_runs_inside_transaction(): void
    {
        $room = Room::factory()->create(['code' => 'KMR-BED1', 'name' => 'Kamar Berisi Bed']);
        Bed::factory()->create(['room_id' => $room->id, 'name' => 'Bed A']);

        $transactionDepths = [];
        DB::listen(function ($query) use (&$transactionDepths): void {
            if (str_contains($query->sql, 'ref_bed') || str_contains($query->sql, 'ref_kamar')) {
                $transactionDepths[] = [
                    'sql' => $query->sql,
                    'level' => DB::transactionLevel(),
                ];
            }
        });

        $response = $this->actingAs($this->user)->deleteJson("/api/v1/master-data/rooms/{$room->id}");

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Kamar tidak dapat dihapus karena masih digunakan oleh data tempat tidur (bed).');

        $bedCheckQueries = array_filter(
            $transactionDepths,
            static fn (array $entry): bool => str_contains($entry['sql'], 'ref_bed') && $entry['level'] >= 1,
        );
        $this->assertNotEmpty($bedCheckQueries);

        $this->assertDatabaseHas('ref_kamar', [
            'id' => $room->id,
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);
        $this->assertNotNull(Room::query()->find($room->id));
    }

    public function test_delete_room_succeeds_when_all_beds_are_soft_deleted(): void
    {
        $room = Room::factory()->create(['code' => 'KMR-BED0', 'name' => 'Kamar Bed Terhapus']);
        $bed = Bed::factory()->create(['room_id' => $room->id, 'name' => 'Bed Lama']);
        $bed->delete();

        $transactionLevels = [];
        DB::listen(function ($query) use (&$transactionLevels): void {
            if (str_contains($query->sql, 'ref_bed') || str_contains($query->sql, 'ref_kamar')) {
                $transactionLevels[] = [
                    'sql' => $query->sql,
                    'level' => DB::transactionLevel(),
                ];
            }
        });

        $response = $this->actingAs($this->user)->deleteJson("/api/v1/master-data/rooms/{$room->id}");

        $response->assertNoContent();

        $this->assertNotEmpty(array_filter(
            $transactionLevels,
            static fn (array $entry): bool => str_contains($entry['sql'], 'ref_bed') && $entry['level'] >= 1,
        ));
        $this->assertNotEmpty(array_filter(
            $transactionLevels,
            static fn (array $entry): bool => str_contains($entry['sql'], 'update') && str_contains($entry['sql'], 'ref_kamar') && $entry['level'] >= 1,
        ));

        $this->assertDatabaseHas('ref_kamar', [
            'id' => $room->id,
            'status' => ActiveFlag::Inactive->value,
        ]);
        $this->assertNull(Room::query()->find($room->id));
    }

    public function test_list_rooms_query_count_remains_constant_across_page_sizes(): void
    {
        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();
        Room::factory()->count(30)->create([
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $resSmall = $this->actingAs($this->user)->getJson('/api/v1/master-data/rooms?per_page=5');
        $smallQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $resSmall->assertOk()->assertJsonCount(5, 'data');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $resLarge = $this->actingAs($this->user)->getJson('/api/v1/master-data/rooms?per_page=30');
        $largeQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $resLarge->assertOk()->assertJsonCount(30, 'data');

        $countDomainQueries = static fn (array $queries): int => count(array_filter(
            $queries,
            static fn (array $entry): bool => str_contains($entry['query'], 'ref_kamar')
                || str_contains($entry['query'], 'ref_bangsal')
                || str_contains($entry['query'], 'ref_lantai')
                || str_contains($entry['query'], 'ref_gedung')
                || str_contains($entry['query'], 'ref_kelas'),
        ));

        $this->assertSame($countDomainQueries($smallQueries), $countDomainQueries($largeQueries));
    }

    public function test_orphan_ward_does_not_break_room_listing_or_detail(): void
    {
        $roomClass = RoomClass::factory()->create(['name' => 'Kelas I']);
        $roomId = DB::table('ref_kamar')->insertGetId([
            'kode' => 'KMR-ORP1',
            'id_bangsal' => 999999,
            'id_kelas' => $roomClass->id,
            'nama' => 'Kamar Yatim',
            'deskripsi' => null,
            'status' => ActiveFlag::Active->value,
            'created_at' => now()->format('Y-m-d H:i:s'),
            'updated_at' => now()->format('Y-m-d H:i:s'),
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);

        $detail = $this->actingAs($this->user)->getJson("/api/v1/master-data/rooms/{$roomId}");
        $detail->assertOk()
            ->assertJsonPath('data.id', $roomId)
            ->assertJsonPath('data.ward', null)
            ->assertJsonPath('data.ward_display_name', null)
            ->assertJsonPath('data.room_class.name', 'Kelas I');

        $list = $this->actingAs($this->user)->getJson('/api/v1/master-data/rooms');
        $list->assertOk()
            ->assertJsonFragment(['id' => $roomId, 'name' => 'Kamar Yatim']);
    }

    public function test_menu_and_action_permissions_are_both_enforced_for_rooms_and_options(): void
    {
        $ward = Ward::factory()->create();
        $roomClass = RoomClass::factory()->create();
        $room = Room::factory()->create(['ward_id' => $ward->id, 'room_class_id' => $roomClass->id]);

        // 1. Punya izin aksi lengkap, tetapi tanpa izin menu SIMRS -> ditolak 403.
        $actionOnlyUser = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_READ,
            User::PERMISSION_MASTER_DATA_WRITE,
            User::PERMISSION_MASTER_DATA_OPTIONS,
        ])->create();

        $this->actingAs($actionOnlyUser)->getJson('/api/v1/master-data/rooms')->assertForbidden();
        $this->actingAs($actionOnlyUser)->getJson("/api/v1/master-data/rooms/{$room->id}")->assertForbidden();
        $this->actingAs($actionOnlyUser)->getJson('/api/v1/master-data/rooms/options')->assertForbidden();
        $this->actingAs($actionOnlyUser)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'name' => 'Kamar Ditolak Menu',
        ])->assertForbidden();
        $this->actingAs($actionOnlyUser)->putJson("/api/v1/master-data/rooms/{$room->id}", [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'name' => 'Edit Ditolak Menu',
        ])->assertForbidden();

        // 2. Punya izin menu kamar, tetapi tanpa izin aksi -> ditolak 403.
        $menuOnlyUser = User::factory()->withPermissions([
            User::MENU_MASTER_DATA_ROOMS,
        ])->create();

        $this->actingAs($menuOnlyUser)->getJson('/api/v1/master-data/rooms')->assertForbidden();
        $this->actingAs($menuOnlyUser)->getJson('/api/v1/master-data/rooms/options')->assertForbidden();
        $this->actingAs($menuOnlyUser)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'name' => 'Kamar Ditolak Aksi',
        ])->assertForbidden();

        // 3. Punya menu bed + izin options -> boleh akses /rooms/options, tetapi tidak CRUD /rooms atau /wards/options.
        $bedOptionsUser = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_OPTIONS,
            User::MENU_MASTER_DATA_BEDS,
        ])->create();

        $this->actingAs($bedOptionsUser)->getJson('/api/v1/master-data/rooms/options')->assertOk();
        $this->actingAs($bedOptionsUser)->getJson('/api/v1/master-data/rooms')->assertForbidden();
        $this->actingAs($bedOptionsUser)->getJson('/api/v1/master-data/wards/options')->assertForbidden();

        // 4. Wildcard masterdata menu mengizinkan seluruh modul Kamar & Fasilitas sesuai aksi yang dimiliki.
        $facilityReader = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_READ,
            User::MENU_MASTER_DATA_WILDCARD,
        ])->create();

        $this->actingAs($facilityReader)->getJson('/api/v1/master-data/rooms')->assertOk();
        $this->actingAs($facilityReader)->getJson('/api/v1/master-data/buildings')->assertOk();
        $this->actingAs($facilityReader)->postJson('/api/v1/master-data/rooms', [
            'ward_id' => $ward->id,
            'room_class_id' => $roomClass->id,
            'name' => 'Kamar Read Only Wildcard',
        ])->assertForbidden();
    }

    public function test_facility_options_endpoints_return_active_sorted_items_and_support_search_and_cross_menu_access(): void
    {
        $prefix = 'OptAcuan';
        $activeBuilding = Building::factory()->create(['name' => "{$prefix} Gedung Beta", 'status' => ActiveFlag::Active->value]);
        Building::factory()->create(['name' => "{$prefix} Gedung Alpha", 'status' => ActiveFlag::Active->value]);
        Building::factory()->create([
            'name' => "{$prefix} Gedung Nonaktif",
            'status' => ActiveFlag::Inactive->value,
            'deleted_at' => '2026-12-01 00:00:00',
        ]);

        $activeFloor = Floor::factory()->create(['building_id' => $activeBuilding->id, 'name' => "{$prefix} Lantai 02"]);
        Floor::factory()->create([
            'building_id' => $activeBuilding->id,
            'name' => "{$prefix} Lantai Off",
            'status' => ActiveFlag::Inactive->value,
            'deleted_at' => '2026-12-01 00:00:00',
        ]);

        $activeWard = Ward::factory()->create(['floor_id' => $activeFloor->id, 'name' => "{$prefix} Bangsal Anggrek"]);
        $roomClass = RoomClass::factory()->create(['name' => "{$prefix} Kelas I"]);
        Room::factory()->create(['ward_id' => $activeWard->id, 'room_class_id' => $roomClass->id, 'name' => "{$prefix} Kamar Sakura"]);

        $floorMenuUser = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_OPTIONS,
            User::MENU_MASTER_DATA_FLOORS,
        ])->create();
        $wardMenuUser = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_OPTIONS,
            User::MENU_MASTER_DATA_WARDS,
        ])->create();
        $roomMenuUser = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_OPTIONS,
            User::MENU_MASTER_DATA_ROOMS,
        ])->create();
        $bedMenuUser = User::factory()->withPermissions([
            User::PERMISSION_MASTER_DATA_OPTIONS,
            User::MENU_MASTER_DATA_BEDS,
        ])->create();

        $this->actingAs($floorMenuUser)->getJson("/api/v1/master-data/buildings/options?search={$prefix}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', "{$prefix} Gedung Alpha")
            ->assertJsonPath('data.1.name', "{$prefix} Gedung Beta");

        $this->actingAs($floorMenuUser)->getJson("/api/v1/master-data/buildings/options?search={$prefix}%20Gedung%20Alpha")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', "{$prefix} Gedung Alpha");

        $this->actingAs($wardMenuUser)->getJson("/api/v1/master-data/floors/options?search={$prefix}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', "{$prefix} Lantai 02");

        $this->actingAs($roomMenuUser)->getJson("/api/v1/master-data/wards/options?search={$prefix}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', "{$prefix} Bangsal Anggrek");

        $this->actingAs($roomMenuUser)->getJson("/api/v1/master-data/room-classes/options?search={$prefix}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', "{$prefix} Kelas I");

        $this->actingAs($bedMenuUser)->getJson("/api/v1/master-data/rooms/options?search={$prefix}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', "{$prefix} Kamar Sakura");
    }
}
