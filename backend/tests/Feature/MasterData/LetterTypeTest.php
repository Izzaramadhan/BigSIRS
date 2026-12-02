<?php

namespace Tests\Feature\MasterData;

use App\Models\LetterType;
use App\Models\User;
use App\Support\DeletedMarker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class LetterTypeTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->admin()->create();
    }

    public function test_can_get_letter_types_list()
    {
        LetterType::factory()->count(15)->create();

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/letter-types');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'description', 'legacy_resource', 'is_active', 'created_at'],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);

        $this->assertCount(10, $response->json('data'));
    }

    public function test_can_search_letter_types()
    {
        LetterType::factory()->create(['name' => 'Surat Keterangan Sehat']);
        LetterType::factory()->create(['name' => 'Surat Rujukan']);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/letter-types?search=Sehat');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
        $this->assertEquals('Surat Keterangan Sehat', $response->json('data.0.name'));
    }

    public function test_can_create_letter_type()
    {
        $payload = [
            'name' => 'Surat Izin',
            'description' => 'Surat untuk izin cuti',
            'is_active' => true,
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/master-data/letter-types', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Surat Izin')
            ->assertJsonPath('data.description', 'Surat untuk izin cuti');

        $this->assertDatabaseHas('ref_jenis_surat', [
            'nama' => 'Surat Izin',
            'deskripsi' => 'Surat untuk izin cuti',
            'status' => '1',
        ]);
    }

    public function test_cannot_create_with_duplicate_name()
    {
        LetterType::factory()->create(['name' => 'Surat Sehat']);

        $payload = [
            'name' => 'Surat Sehat',
            'is_active' => true,
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/master-data/letter-types', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_can_update_letter_type()
    {
        $letterType = LetterType::factory()->create([
            'name' => 'Surat Awal',
        ]);

        $payload = [
            'name' => 'Surat Baru',
            'description' => 'Deskripsi baru',
            'is_active' => false,
        ];

        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/master-data/letter-types/{$letterType->id}", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Surat Baru');

        $this->assertDatabaseHas('ref_jenis_surat', [
            'id' => $letterType->id,
            'nama' => 'Surat Baru',
            'deskripsi' => 'Deskripsi baru',
            'status' => '0',
        ]);
    }

    public function test_can_update_letter_type_status()
    {
        $letterType = LetterType::factory()->create([
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)
            ->patchJson("/api/v1/master-data/letter-types/{$letterType->id}/status", [
                'is_active' => false,
            ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('ref_jenis_surat', [
            'id' => $letterType->id,
            'status' => '0',
        ]);
    }

    public function test_can_delete_letter_type()
    {
        $letterType = LetterType::factory()->create();

        $response = $this->actingAs($this->user)
            ->deleteJson("/api/v1/master-data/letter-types/{$letterType->id}");

        $response->assertStatus(200);

        $this->assertDatabaseHas('ref_jenis_surat', [
            'id' => $letterType->id,
        ]);
        $this->assertDatabaseMissing('ref_jenis_surat', [
            'id' => $letterType->id,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ]);
    }

    public function test_update_returns_404_when_letter_type_not_found()
    {
        $response = $this->actingAs($this->user)
            ->putJson('/api/v1/master-data/letter-types/999999', [
                'name' => 'Surat Baru',
            ]);

        $response->assertStatus(404);
    }

    public function test_unauthenticated_user_cannot_update_letter_type()
    {
        $letterType = LetterType::factory()->create([
            'name' => 'Surat Awal',
        ]);

        $response = $this->putJson("/api/v1/master-data/letter-types/{$letterType->id}", [
            'name' => 'Surat Baru',
        ]);

        $response->assertStatus(401);
        $this->assertDatabaseHas('ref_jenis_surat', [
            'id' => $letterType->id,
            'nama' => 'Surat Awal',
        ]);
    }

    public function test_update_validates_payload_422_and_duplicate_name()
    {
        LetterType::factory()->create(['name' => 'Surat Sudah Ada']);
        $letterType = LetterType::factory()->create(['name' => 'Surat Awal']);

        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/master-data/letter-types/{$letterType->id}", [
                'name' => 'Surat Sudah Ada',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_update_authorizes_resolved_letter_type_model_and_enforces_403_when_denied()
    {
        $letterType = LetterType::factory()->create([
            'name' => 'Surat Awal',
        ]);

        $capturedTarget = null;
        Gate::before(function ($user, string $ability, array $arguments) use (&$capturedTarget) {
            if ($ability === 'update') {
                $capturedTarget = $arguments[0] ?? null;

                return false;
            }

            return null;
        });

        $response = $this->actingAs($this->user)
            ->putJson("/api/v1/master-data/letter-types/{$letterType->id}", [
                'name' => 'Surat Baru',
            ]);

        $response->assertStatus(403);
        $this->assertInstanceOf(LetterType::class, $capturedTarget);
        $this->assertSame($letterType->id, $capturedTarget->id);
        $this->assertDatabaseHas('ref_jenis_surat', [
            'id' => $letterType->id,
            'nama' => 'Surat Awal',
        ]);
    }
}
