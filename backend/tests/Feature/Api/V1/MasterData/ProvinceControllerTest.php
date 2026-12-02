<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Support\LegacyAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProvinceControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        DB::purge('legacy');
        LegacyAccess::clearCache();

        $this->user = User::factory()->admin()->create();
    }

    public function test_unified_ref_provinsi_table_has_deleted_marker_column(): void
    {
        $this->assertTrue(Schema::hasTable('ref_provinsi'));
        $this->assertTrue(Schema::hasColumn('ref_provinsi', 'deleted_at'));
    }

    public function test_can_create_province_with_unique_name(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/provinces', [
            'name' => 'JAWA BARAT',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'JAWA BARAT');

        $this->assertDatabaseHas('ref_provinsi', [
            'nama' => 'JAWA BARAT',
        ]);
    }

    public function test_cannot_create_province_with_duplicate_name(): void
    {
        Province::factory()->create(['name' => 'JAWA TIMUR']);

        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/provinces', [
            'name' => '  JAWA   TIMUR  ',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_can_update_province_keeping_own_name(): void
    {
        $province = Province::factory()->create(['name' => 'JAWA TENGAH']);

        $response = $this->actingAs($this->user)->putJson("/api/v1/master-data/provinces/{$province->id}", [
            'name' => 'JAWA TENGAH',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $province->id)
            ->assertJsonPath('data.name', 'JAWA TENGAH');
    }

    public function test_cannot_update_province_with_another_provinces_name(): void
    {
        Province::factory()->create(['name' => 'BANTEN']);
        $province = Province::factory()->create(['name' => 'BALI']);

        $response = $this->actingAs($this->user)->putJson("/api/v1/master-data/provinces/{$province->id}", [
            'name' => 'BANTEN',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        $this->assertDatabaseHas('ref_provinsi', [
            'id' => $province->id,
            'nama' => 'BALI',
        ]);
    }

    public function test_can_update_province_with_new_name(): void
    {
        $province = Province::factory()->create(['name' => 'PROVINSI LAMA']);

        $response = $this->actingAs($this->user)->putJson("/api/v1/master-data/provinces/{$province->id}", [
            'name' => 'PROVINSI BARU',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'PROVINSI BARU');

        $this->assertDatabaseHas('ref_provinsi', [
            'id' => $province->id,
            'nama' => 'PROVINSI BARU',
        ]);
    }

    public function test_create_province_requires_name(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/master-data/provinces', [
            'name' => '   ',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_create_and_update_province_validate_name_max_length(): void
    {
        $tooLongName = str_repeat('A', 256);

        $createResponse = $this->actingAs($this->user)->postJson('/api/v1/master-data/provinces', [
            'name' => $tooLongName,
        ]);
        $createResponse->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        $province = Province::factory()->create(['name' => 'SUMATERA BARAT']);

        $updateResponse = $this->actingAs($this->user)->putJson("/api/v1/master-data/provinces/{$province->id}", [
            'name' => $tooLongName,
        ]);
        $updateResponse->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_internal_province_preserves_regency_relation_lookup_and_delete_protection(): void
    {
        $province = Province::factory()->create(['name' => 'DI YOGYAKARTA']);
        $regency = Regency::factory()->create([
            'province_id' => $province->id,
            'name' => 'KABUPATEN SLEMAN',
        ]);

        // Lookup provinsi mengembalikan data internal
        $this->actingAs($this->user)
            ->getJson('/api/v1/lookups/provinces?search=YOGYAKARTA')
            ->assertOk()
            ->assertJsonFragment(['id' => $province->id, 'name' => 'DI YOGYAKARTA']);

        // Update nama tetap mempertahankan ID dan relasi ke Regency
        $this->actingAs($this->user)
            ->putJson("/api/v1/master-data/provinces/{$province->id}", [
                'name' => 'DAERAH ISTIMEWA YOGYAKARTA',
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $province->id);

        $this->assertDatabaseHas('ref_kabupaten', [
            'id' => (string) $regency->id,
            'id_provinsi' => (string) $province->id,
        ]);

        // Provinsi yang masih dipakai Regency dilindungi dengan HTTP 409
        $this->actingAs($this->user)
            ->deleteJson("/api/v1/master-data/provinces/{$province->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Provinsi masih digunakan dan tidak dapat dihapus.');

        $regency->delete();

        // Setelah Regency dihapus, Provinsi dapat dihapus
        $this->actingAs($this->user)
            ->deleteJson("/api/v1/master-data/provinces/{$province->id}")
            ->assertNoContent();
    }

    public function test_unified_index_search_and_filters_work_without_crashing(): void
    {
        $jabar = Province::factory()->create(['name' => 'JAWA BARAT', 'code' => '32']);
        Province::factory()->create(['name' => 'JAWA TIMUR', 'code' => '35']);

        $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/provinces')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/provinces?search=BARAT')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $jabar->id)
            ->assertJsonPath('data.0.legacy_id', $jabar->id)
            ->assertJsonPath('data.0.code', '32')
            ->assertJsonPath('data.0.is_active', true);

        $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/provinces?is_active=1')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/provinces?search=32')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $jabar->id);

        $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/provinces?sort=code')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_unified_store_and_update_support_code_and_is_active_fields(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/master-data/provinces', [
            'name' => 'SULAWESI SELATAN',
            'code' => '73',
            'is_active' => true,
        ])->assertCreated()
            ->assertJsonPath('data.code', '73')
            ->assertJsonPath('data.is_active', true);

        $this->actingAs($this->user)->postJson('/api/v1/master-data/provinces', [
            'name' => 'KALIMANTAN SELATAN',
            'is_active' => false,
        ])->assertCreated()
            ->assertJsonPath('data.is_active', false);

        $province = Province::factory()->create(['name' => 'SULAWESI UTARA', 'code' => '71']);

        $this->actingAs($this->user)->putJson("/api/v1/master-data/provinces/{$province->id}", [
            'name' => 'SULAWESI UTARA UPDATE',
            'code' => '71',
        ])->assertOk()
            ->assertJsonPath('data.name', 'SULAWESI UTARA UPDATE')
            ->assertJsonPath('data.code', '71');

        $this->actingAs($this->user)->putJson("/api/v1/master-data/provinces/{$province->id}", [
            'name' => 'SULAWESI UTARA INACTIVE',
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->actingAs($this->user)->putJson("/api/v1/master-data/provinces/{$province->id}", [
            'name' => 'SULAWESI UTARA REVISI',
            'code' => null,
            'is_active' => null,
        ])->assertOk()
            ->assertJsonPath('data.name', 'SULAWESI UTARA REVISI')
            ->assertJsonPath('data.legacy_id', $province->id);
    }

    public function test_internal_show_returns_clean_resource_shape(): void
    {
        $province = Province::factory()->create(['name' => 'KALIMANTAN TIMUR', 'code' => '64']);

        $this->actingAs($this->user)
            ->getJson("/api/v1/master-data/provinces/{$province->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $province->id)
            ->assertJsonPath('data.legacy_id', $province->id)
            ->assertJsonPath('data.name', 'KALIMANTAN TIMUR')
            ->assertJsonPath('data.code', '64')
            ->assertJsonPath('data.is_active', true);
    }
}
