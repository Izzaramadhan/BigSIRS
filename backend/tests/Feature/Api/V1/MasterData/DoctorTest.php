<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Models\Employee;
use App\Models\MasterData\Doctor;
use App\Models\MasterData\Specialization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DoctorTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->admin()->create();
    }

    public function test_endpoints_require_authentication()
    {
        $doctor = Doctor::factory()->create();

        $this->getJson('/api/v1/master-data/doctors')->assertUnauthorized();
        $this->postJson('/api/v1/master-data/doctors', [])->assertUnauthorized();
        $this->getJson('/api/v1/master-data/doctors/'.$doctor->id)->assertUnauthorized();
        $this->putJson('/api/v1/master-data/doctors/'.$doctor->id, [])->assertUnauthorized();
        $this->patchJson('/api/v1/master-data/doctors/'.$doctor->id.'/status', ['is_active' => false])->assertUnauthorized();
        $this->deleteJson('/api/v1/master-data/doctors/'.$doctor->id)->assertUnauthorized();
        $this->getJson('/api/v1/lookups/doctors')->assertUnauthorized();
        $this->getJson('/api/debug/doctors/'.$doctor->id)->assertNotFound();
    }

    public function test_can_list_doctors_with_pagination()
    {
        Doctor::factory()->count(15)->create();

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/doctors');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'specialization'],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);

        $this->assertCount(10, $response->json('data'));
    }

    public function test_can_search_by_name()
    {
        $employee = Employee::factory()->create(['name' => 'Dr. Budi Santoso']);
        $doctor = Doctor::factory()->create(['employee_id' => $employee->id]);
        Doctor::factory()->create(); // Another one

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/doctors?search=Budi');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Dr. Budi Santoso');
    }

    public function test_can_search_by_nik()
    {
        $employee = Employee::factory()->create(['national_id' => '330123456789']);
        $doctor = Doctor::factory()->create(['employee_id' => $employee->id]);
        Doctor::factory()->create();

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/doctors?search=330123');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $doctor->id);
    }

    public function test_non_doctor_employee_does_not_appear_in_search()
    {
        $employee = Employee::factory()->create(['name' => 'Budi Bukan Dokter']);
        // Do NOT create a doctor profile for this employee

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/doctors?search=Budi');

        $response->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_can_filter_by_specialization()
    {
        $spec1 = Specialization::factory()->create();
        $spec2 = Specialization::factory()->create();

        Doctor::factory()->create(['specialization_id' => $spec1->id]);
        Doctor::factory()->create(['specialization_id' => $spec2->id]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/doctors?specialization_id='.$spec1->id);

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.specialization.id', $spec1->id);
    }

    public function test_can_filter_by_status()
    {
        Doctor::factory()->create(['is_active' => true]);
        Doctor::factory()->create(['is_active' => false]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/doctors?status=1');

        $response->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_can_create_doctor_with_existing_employee()
    {
        Storage::fake('public');

        $employee = Employee::factory()->create();
        $spec = Specialization::factory()->create();

        $data = [
            'employee_id' => $employee->id,
            'person' => [
                'name' => $employee->name,
                'gender' => 'L',
                'national_id' => '1234567890123456',
            ],
            'professional' => [
                'specialization_id' => $spec->id,
                'str_number' => 'STR123',
                'sip_number' => 'SIP123',
                'sip_valid_until' => '2030-12-31',
                'bpjs_dpjp_code' => 'DPJP1',
                'is_active' => true,
            ],
            'signature' => UploadedFile::fake()->createWithContent('ttd.jpg', 'fake-image-content')->mimeType('image/jpeg'),
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/master-data/doctors', $data);

        $response->assertCreated()
            ->assertJsonPath('data.name', $employee->name);

        $this->assertDatabaseHas('ref_dokter', [
            'id_mpi' => $employee->id_mpi,
            'no_str' => 'STR123',
        ]);
    }

    public function test_cannot_create_duplicate_doctor_for_same_employee()
    {
        $doctor = Doctor::factory()->create();

        $data = [
            'employee_id' => $doctor->employee_id,
            'person' => ['name' => 'test', 'gender' => 'L'],
            'professional' => ['specialization_id' => 1],
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/master-data/doctors', $data);

        $response->assertJsonValidationErrors(['employee_id']);
    }

    public function test_can_show_doctor_detail()
    {
        $doctor = Doctor::factory()->create();

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/doctors/'.$doctor->id);

        $response->assertOk()
            ->assertJsonPath('data.id', $doctor->id)
            ->assertJsonStructure([
                'data' => [
                    'str_number',
                    'sip_number',
                    'has_signature',
                    'employee' => [
                        'id',
                        'national_id',
                        'name',
                        'education_id',
                        'occupation_id',
                        'province_id',
                        'regency_id',
                        'district_id',
                        'village_id',
                    ],
                ],
            ]);
    }

    public function test_can_update_doctor()
    {
        $employee = Employee::factory()->create(['name' => 'Old Name']);
        $doctor = Doctor::factory()->create(['str_number' => 'OLD', 'employee_id' => $employee->id]);
        $spec = Specialization::factory()->create();

        $data = [
            'employee_id' => $doctor->employee_id,
            'person' => [
                'name' => 'New Name',
                'gender' => 'P',
            ],
            'professional' => [
                'specialization_id' => $spec->id,
                'str_number' => 'NEW_STR',
                'is_active' => true,
            ],
        ];

        $response = $this->actingAs($this->user)
            ->putJson('/api/v1/master-data/doctors/'.$doctor->id, $data);

        $response->assertOk();
        $this->assertDatabaseHas('ref_dokter', [
            'id' => $doctor->id,
            'no_str' => 'NEW_STR',
        ]);
        $this->assertDatabaseHas('master_person_index', [
            'id' => $employee->id_mpi,
            'nama' => 'New Name',
        ]);
    }

    public function test_unique_validation_ignores_self_on_update()
    {
        $employee = Employee::factory()->create();
        $doctor = Doctor::factory()->create(['sip_number' => 'SIP1', 'employee_id' => $employee->id]);
        $spec = Specialization::factory()->create();

        $data = [
            'employee_id' => $doctor->employee_id,
            'person' => [
                'name' => $employee->name,
                'gender' => 'L',
            ],
            'professional' => [
                'specialization_id' => $spec->id,
                'sip_number' => 'SIP1',
                'is_active' => true,
            ],
        ];

        $response = $this->actingAs($this->user)
            ->putJson('/api/v1/master-data/doctors/'.$doctor->id, $data);

        $response->assertOk(); // No validation error
    }

    public function test_cannot_update_doctor_to_employee_owned_by_another_doctor()
    {
        $doctor1 = Doctor::factory()->create();
        $doctor2 = Doctor::factory()->create();
        $spec = Specialization::factory()->create();

        $response = $this->actingAs($this->user)
            ->putJson('/api/v1/master-data/doctors/'.$doctor1->id, [
                'employee_id' => $doctor2->employee_id,
                'person' => [
                    'name' => 'Dokter Satu',
                    'gender' => 'L',
                ],
                'professional' => [
                    'specialization_id' => $spec->id,
                ],
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['employee_id']);
    }

    public function test_can_explicitly_clear_allergies_on_update()
    {
        $employee = Employee::factory()->create([
            'name' => 'dr. Alergi',
            'gender' => 'L',
            'allergies' => 'Penisilin',
        ]);
        $doctor = Doctor::factory()->create(['employee_id' => $employee->id]);
        $spec = Specialization::factory()->create();

        $response = $this->actingAs($this->user)
            ->post('/api/v1/master-data/doctors/'.$doctor->id, [
                '_method' => 'PUT',
                'person' => [
                    'name' => 'dr. Alergi',
                    'gender' => 'L',
                    'allergies' => '',
                ],
                'professional' => [
                    'specialization_id' => $spec->id,
                ],
            ]);

        $response->assertOk()
            ->assertJsonPath('data.employee.allergies', null);

        $this->assertDatabaseHas('master_person_index', [
            'id' => $employee->id_mpi,
            'alergi_lainnya' => null,
        ]);
    }

    public function test_create_validates_gender_is_required()
    {
        $employee = Employee::factory()->create();
        $spec = Specialization::factory()->create();

        $data = [
            'employee_id' => $employee->id,
            'person' => [
                'name' => $employee->name,
                // gender is missing
            ],
            'professional' => [
                'specialization_id' => $spec->id,
            ],
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/master-data/doctors', $data);

        $response->assertJsonValidationErrors(['person.gender']);
    }

    public function test_create_validates_gender_is_valid_enum()
    {
        $employee = Employee::factory()->create();
        $spec = Specialization::factory()->create();

        $data = [
            'employee_id' => $employee->id,
            'person' => [
                'name' => $employee->name,
                'gender' => 'INVALID_GENDER',
            ],
            'professional' => [
                'specialization_id' => $spec->id,
            ],
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/master-data/doctors', $data);

        $response->assertJsonValidationErrors(['person.gender']);
    }

    public function test_update_validates_gender_is_required()
    {
        $employee = Employee::factory()->create(['name' => 'Old Name', 'gender' => 'L']);
        $doctor = Doctor::factory()->create(['employee_id' => $employee->id]);
        $spec = Specialization::factory()->create();

        $data = [
            'employee_id' => $doctor->employee_id,
            'person' => [
                'name' => 'New Name',
                // gender is missing
            ],
            'professional' => [
                'specialization_id' => $spec->id,
            ],
        ];

        $response = $this->actingAs($this->user)
            ->putJson('/api/v1/master-data/doctors/'.$doctor->id, $data);

        $response->assertJsonValidationErrors(['person.gender']);
    }

    public function test_can_update_status()
    {
        $doctor = Doctor::factory()->create(['is_active' => true]);

        $response = $this->actingAs($this->user)
            ->patchJson('/api/v1/master-data/doctors/'.$doctor->id.'/status', [
                'is_active' => false,
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('ref_dokter', [
            'id' => $doctor->id,
            'status' => '0',
        ]);
    }

    public function test_archive_does_not_delete_employee()
    {
        $doctor = Doctor::factory()->create();
        $employeeId = $doctor->employee_id;

        $response = $this->actingAs($this->user)
            ->deleteJson('/api/v1/master-data/doctors/'.$doctor->id);

        $response->assertNoContent();

        $doctorRow = \Illuminate\Support\Facades\DB::table('ref_dokter')->where('id', $doctor->id)->first();
        $this->assertNotNull($doctorRow);
        $this->assertSame('0', $doctorRow->status);
        $this->assertTrue(\App\Support\DeletedMarker::isMarkedDeleted($doctorRow->deleted_at));
        $this->assertDatabaseHas('ref_pegawai', ['id' => $employeeId, 'deleted_at' => null]);
    }

    public function test_lookup_only_returns_safe_fields()
    {
        Doctor::factory()->create();

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/lookups/doctors');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'label', 'name', 'specialization_name', 'is_active'],
                ],
            ]);

        // Assert no sensitive fields are present
        $first = $response->json('data.0');
        $this->assertArrayNotHasKey('nik', $first);
        $this->assertArrayNotHasKey('sip_number', $first);
    }

    public function test_debug_doctor_route_is_removed_and_never_exposes_profile()
    {
        $employee = Employee::factory()->create([
            'name' => 'dr. Rahasia',
            'national_id' => '3301018501010099',
            'address' => 'Jl. Rahasia No. 99',
            'phone' => '081200009999',
        ]);
        $doctor = Doctor::factory()->create([
            'employee_id' => $employee->id,
            'str_number' => 'STR-RAHASIA-99',
            'sip_number' => 'SIP-RAHASIA-99',
        ]);

        $guestRes = $this->getJson('/api/debug/doctors/'.$doctor->id);
        $guestRes->assertNotFound();
        $this->assertStringNotContainsString('STR-RAHASIA-99', $guestRes->getContent());
        $this->assertStringNotContainsString('3301018501010099', $guestRes->getContent());

        $authRes = $this->actingAs($this->user)->getJson('/api/debug/doctors/'.$doctor->id);
        $authRes->assertNotFound();
        $this->assertStringNotContainsString('SIP-RAHASIA-99', $authRes->getContent());
    }

    public function test_official_doctor_endpoints_check_permissions_before_returning_full_profile_or_mutating()
    {
        $employee = Employee::factory()->create([
            'name' => 'dr. Sensitif, Sp.PD',
            'national_id' => '3301018501010077',
            'address' => 'Jl. Pribadi No. 7',
            'phone' => '081277778888',
            'gender' => 'L',
        ]);
        $spec = Specialization::factory()->create();
        $doctor = Doctor::factory()->create([
            'employee_id' => $employee->id,
            'specialization_id' => $spec->id,
            'str_number' => 'STR-PRIV-77',
            'sip_number' => 'SIP-PRIV-77',
            'is_active' => true,
        ]);

        // 1. Denying 'view' must return 403 BEFORE returning full profile, and authorize the resolved Doctor model
        $capturedViewTarget = null;
        Gate::before(function ($user, string $ability, array $arguments) use (&$capturedViewTarget) {
            if ($ability === 'view') {
                $capturedViewTarget = $arguments[0] ?? null;

                return false;
            }

            return null;
        });

        $showRes = $this->actingAs($this->user)->getJson('/api/v1/master-data/doctors/'.$doctor->id);
        $showRes->assertForbidden()
            ->assertJsonMissingPath('data.str_number')
            ->assertJsonMissingPath('data.sip_number')
            ->assertJsonMissingPath('data.employee');
        $this->assertStringNotContainsString('STR-PRIV-77', $showRes->getContent());
        $this->assertStringNotContainsString('3301018501010077', $showRes->getContent());
        $this->assertInstanceOf(Doctor::class, $capturedViewTarget);
        $this->assertSame($doctor->id, $capturedViewTarget->id);

        // Safe lookup dropdown remains accessible without exposing PII/SIP/STR
        $this->actingAs($this->user)
            ->getJson('/api/v1/lookups/doctors')
            ->assertOk()
            ->assertJsonMissingPath('data.0.str_number')
            ->assertJsonMissingPath('data.0.sip_number');

        // 2. Denying other CRUD abilities returns 403 and prevents DB mutations
        Gate::before(function ($user, string $ability) {
            if (in_array($ability, ['viewAny', 'create', 'update', 'updateStatus', 'delete'], true)) {
                return false;
            }

            return null;
        });

        $this->actingAs($this->user)->getJson('/api/v1/master-data/doctors')->assertForbidden();
        $this->actingAs($this->user)->postJson('/api/v1/master-data/doctors', [])->assertForbidden();
        $this->actingAs($this->user)->putJson('/api/v1/master-data/doctors/'.$doctor->id, [])->assertForbidden();
        $this->actingAs($this->user)->patchJson('/api/v1/master-data/doctors/'.$doctor->id.'/status', ['is_active' => false])->assertForbidden();
        $this->actingAs($this->user)->deleteJson('/api/v1/master-data/doctors/'.$doctor->id)->assertForbidden();

        $this->assertDatabaseHas('ref_dokter', [
            'id' => $doctor->id,
            'status' => '1',
            'deleted_at' => \App\Support\DeletedMarker::ACTIVE_DATETIME,
        ]);
    }
}
