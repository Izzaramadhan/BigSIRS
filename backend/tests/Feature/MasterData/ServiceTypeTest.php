<?php

namespace Tests\Feature\MasterData;

use App\Models\ServiceType;
use App\Models\User;
use App\Support\DeletedMarker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceTypeTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->admin()->create();
    }

    public function test_can_list_service_types()
    {
        ServiceType::create(['name' => 'Layanan A']);
        ServiceType::create(['name' => 'Layanan B']);

        $response = $this->actingAs($this->user, 'sanctum')->getJson('/api/v1/master-data/service-types');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    public function test_can_create_service_type()
    {
        $payload = [
            'name' => 'Layanan Baru',
        ];

        $response = $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/master-data/service-types', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Layanan Baru');

        $this->assertDatabaseHas('ref_jenis_layanan', [
            'nama' => 'Layanan Baru',
        ]);
    }

    public function test_cannot_create_duplicate_service_type()
    {
        ServiceType::create(['name' => 'Layanan Duplikat']);

        $payload = [
            'name' => 'Layanan Duplikat',
        ];

        $response = $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/master-data/service-types', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('name');
    }

    public function test_can_update_service_type()
    {
        $serviceType = ServiceType::create(['name' => 'Layanan Lama']);

        $payload = [
            'name' => 'Layanan Diperbarui',
        ];

        $response = $this->actingAs($this->user, 'sanctum')->putJson("/api/v1/master-data/service-types/{$serviceType->id}", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Layanan Diperbarui');
    }

    public function test_can_delete_service_type()
    {
        $serviceType = ServiceType::create(['name' => 'Layanan Hapus']);

        $response = $this->actingAs($this->user, 'sanctum')->deleteJson("/api/v1/master-data/service-types/{$serviceType->id}");

        $response->assertStatus(204);
        $this->assertDatabaseHas('ref_jenis_layanan', ['id' => $serviceType->id]);
        $this->assertDatabaseMissing('ref_jenis_layanan', ['id' => $serviceType->id, 'deleted_at' => DeletedMarker::ACTIVE_DATETIME]);
    }
}
