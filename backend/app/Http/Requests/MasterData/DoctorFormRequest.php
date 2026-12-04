<?php

namespace App\Http\Requests\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Employee;
use App\Models\MasterData\Doctor;
use App\Models\User;
use App\Support\LegacyAccess;
use App\Support\SimrsRule;
use App\Support\SimrsSdmConnection;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

abstract class DoctorFormRequest extends FacilityFormRequest
{
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        $doctorId = $this->targetDoctorId();
        if ($doctorId !== null && $doctorId !== '') {
            $doctor = Doctor::findOrFail($doctorId);

            return Gate::allows('update', $doctor);
        }

        return Gate::allows('create', Doctor::class);
    }

    protected function requiredMenuPermission(): string
    {
        return User::MENU_MASTER_DATA_DOCTORS;
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'employee_id' => $this->normalizeIdentifier($this->input('employee_id')),
        ];

        $person = $this->input('person');
        if (is_array($person)) {
            $regencyId = $person['regency_id'] ?? $person['city_id'] ?? null;
            if (array_key_exists('name', $person)) {
                $person['name'] = $this->normalizeInlineText($person['name']);
            }
            foreach (['national_id', 'ihs_number', 'birth_place', 'nationality', 'religion', 'marital_status', 'postal_code', 'phone'] as $key) {
                if (array_key_exists($key, $person)) {
                    $person[$key] = $this->normalizeNullableInlineText($person[$key]);
                }
            }
            if (array_key_exists('address', $person)) {
                $person['address'] = $this->normalizeNullableText($person['address']);
            }
            if (array_key_exists('gender', $person) && is_string($person['gender'])) {
                $trimmed = strtoupper(trim($person['gender']));
                $person['gender'] = $trimmed === '' ? null : $trimmed;
            }
            if (array_key_exists('blood_type', $person) && is_string($person['blood_type']) && trim($person['blood_type']) === '') {
                $person['blood_type'] = null;
            }
            if (array_key_exists('regency_id', $person) || array_key_exists('city_id', $person)) {
                $person['regency_id'] = $this->normalizeNullableInlineText($regencyId !== null ? (string) $regencyId : null);
            }
            foreach (['province_id', 'district_id', 'village_id'] as $regionKey) {
                if (array_key_exists($regionKey, $person)) {
                    $person[$regionKey] = $this->normalizeNullableInlineText(
                        $person[$regionKey] !== null ? (string) $person[$regionKey] : null
                    );
                }
            }
            foreach (['education_id', 'occupation_id'] as $idKey) {
                if (array_key_exists($idKey, $person)) {
                    $person[$idKey] = $this->normalizeIdentifier($person[$idKey]);
                }
            }
            $merge['person'] = $person;
        }

        $professional = $this->input('professional');
        if (is_array($professional)) {
            if (array_key_exists('specialization_id', $professional)) {
                $professional['specialization_id'] = $this->normalizeIdentifier($professional['specialization_id']);
            }
            foreach (['str_number', 'sip_number', 'bpjs_dpjp_code'] as $key) {
                if (array_key_exists($key, $professional)) {
                    $professional[$key] = $this->normalizeNullableInlineText($professional[$key]);
                }
            }
            if (array_key_exists('is_active', $professional) && ! is_bool($professional['is_active'])) {
                $parsed = filter_var($professional['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($parsed !== null) {
                    $professional['is_active'] = $parsed;
                }
            }
            $merge['professional'] = $professional;
        }

        if ($this->has('remove_signature') && ! is_bool($this->input('remove_signature'))) {
            $parsed = filter_var($this->input('remove_signature'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $merge['remove_signature'] = $parsed;
            }
        }

        $this->merge($merge);
    }

    protected function targetDoctorId(): mixed
    {
        return null;
    }

    protected function targetMpiId(): mixed
    {
        $employeeId = $this->input('employee_id');
        if (is_numeric($employeeId) && (int) $employeeId > 0) {
            return Employee::withoutGlobalScopes()->whereKey((int) $employeeId)->value('id_mpi');
        }

        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $doctorId = $this->targetDoctorId();
        $mpiId = $this->targetMpiId();
        $doctorConnection = SimrsSdmConnection::forTable('ref_dokter');
        $specConnection = ($doctorConnection === 'legacy' && ! LegacyAccess::hasTable('ref_spesialisasi'))
            ? null
            : $doctorConnection;
        $activeSdmConnName = $doctorConnection ?? (string) config('database.default');

        return [
            'employee_id' => [
                'nullable',
                'integer',
                SimrsRule::exists(
                    table: 'ref_pegawai',
                    column: 'id',
                    message: 'Pegawai tidak ditemukan.',
                    connection: $doctorConnection,
                    checkDeletedMarker: false,
                    activeStatus: ActiveFlag::Active->value,
                ),
                function (string $attribute, mixed $value, Closure $fail) use ($doctorId, $activeSdmConnName): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $employee = Employee::on($activeSdmConnName)->withoutGlobalScopes()->find($value);
                    if ($employee === null || $employee->id_mpi === null) {
                        return;
                    }

                    $existing = Doctor::on($activeSdmConnName)->where('id_mpi', $employee->id_mpi);
                    if ($doctorId !== null && $doctorId !== '') {
                        $existing->where('id', '!=', $doctorId);
                    }

                    if ($existing->exists()) {
                        $fail('Pegawai ini sudah terdaftar sebagai dokter.');
                    }
                },
            ],
            'person' => ['required', 'array'],
            'person.national_id' => [
                'nullable',
                'string',
                'max:32',
                SimrsRule::unique(
                    table: 'master_person_index',
                    column: 'no_ktp',
                    message: 'NIK sudah terdaftar pada data person lain.',
                    ignoreId: $mpiId,
                    caseInsensitive: false,
                    connection: $doctorConnection,
                ),
            ],
            'person.ihs_number' => ['nullable', 'string', 'max:255'],
            'person.name' => ['required', 'string', 'max:150'],
            'person.birth_place' => ['nullable', 'string', 'max:100'],
            'person.birth_date' => ['nullable', 'date'],
            'person.gender' => ['required', Rule::in(['L', 'P'])],
            'person.nationality' => ['nullable', Rule::in(['WNI', 'WNA'])],
            'person.blood_type' => ['nullable', Rule::in(['A', 'B', 'AB', 'O', '-', 'Unknown'])],
            'person.allergies' => ['nullable', 'string'],
            'person.religion' => ['nullable', 'string', 'max:50'],
            'person.marital_status' => ['nullable', 'string', 'max:50'],
            'person.address' => ['nullable', 'string'],
            'person.postal_code' => ['nullable', 'string', 'max:50'],
            'person.province_id' => ['nullable', 'string', 'max:20'],
            'person.regency_id' => ['nullable', 'string', 'max:20'],
            'person.district_id' => ['nullable', 'string', 'max:20'],
            'person.village_id' => ['nullable', 'string', 'max:20'],
            'person.phone' => ['nullable', 'string', 'max:50'],
            'person.education_id' => ['nullable', 'integer'],
            'person.occupation_id' => ['nullable', 'integer'],
            'professional' => ['required', 'array'],
            'professional.specialization_id' => [
                'required',
                'integer',
                SimrsRule::exists('ref_spesialisasi', 'id', 'Spesialisasi yang dipilih tidak valid.', connection: $specConnection),
            ],
            'professional.str_number' => ['nullable', 'string', 'max:50'],
            'professional.sip_number' => [
                'nullable',
                'string',
                'max:255',
                SimrsRule::unique(
                    table: 'ref_dokter',
                    column: 'sip',
                    message: 'Nomor SIP sudah digunakan dokter lain.',
                    ignoreId: $doctorId,
                    caseInsensitive: false,
                    connection: $doctorConnection,
                ),
            ],
            'professional.sip_valid_until' => ['nullable', 'date'],
            'professional.bpjs_dpjp_code' => ['nullable', 'string', 'max:255'],
            'professional.is_active' => ['nullable', 'boolean'],
            'signature' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:2048'],
            'remove_signature' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'signature.image' => 'File tanda tangan harus berupa gambar.',
            'signature.mimes' => 'Format tanda tangan harus berupa jpeg, png, atau jpg.',
            'signature.max' => 'Ukuran tanda tangan maksimal 2MB.',
        ];
    }

    /**
     * Petakan hanya field yang dikirim pada request agar partial update tidak menimpa data lain.
     *
     * @return array{employee_id: ?int, person: array<string, mixed>, doctor: array<string, mixed>, remove_signature: bool}
     */
    public function toPayloads(): array
    {
        $validated = $this->validated();
        $personInput = $validated['person'] ?? [];
        $professionalInput = $validated['professional'] ?? [];

        $personColumns = [];
        $personMap = [
            'name' => 'nama',
            'national_id' => 'no_ktp',
            'ihs_number' => 'ihs_id',
            'birth_place' => 'tempat_lahir',
            'birth_date' => 'tgl_lahir',
            'gender' => 'gender',
            'nationality' => 'kebangsaan',
            'blood_type' => 'gol_darah',
            'allergies' => 'alergi_lainnya',
            'religion' => 'agama',
            'marital_status' => 'status_perkawinan',
            'address' => 'alamat',
            'postal_code' => 'kode_pos',
            'province_id' => 'id_provinsi',
            'regency_id' => 'id_kabupaten',
            'district_id' => 'id_kecamatan',
            'village_id' => 'id_kelurahan',
            'phone' => 'no_hp',
            'education_id' => 'id_pendidikan',
            'occupation_id' => 'id_pekerjaan',
        ];

        foreach ($personMap as $inputKey => $column) {
            if (! array_key_exists($inputKey, $personInput)) {
                continue;
            }

            $value = $personInput[$inputKey];
            if ($inputKey === 'phone') {
                $value = (string) ($value ?? '');
            } elseif ($inputKey === 'blood_type' && $value === 'Unknown') {
                $value = '-';
            }

            $personColumns[$column] = $value;
        }

        $doctorColumns = [];
        $doctorMap = [
            'specialization_id' => 'id_spesialisasi',
            'str_number' => 'no_str',
            'sip_number' => 'sip',
            'sip_valid_until' => 'masa_berlaku',
            'bpjs_dpjp_code' => 'kode_dpjp',
        ];

        foreach ($doctorMap as $inputKey => $column) {
            if (array_key_exists($inputKey, $professionalInput)) {
                $doctorColumns[$column] = $professionalInput[$inputKey];
            }
        }

        if (array_key_exists('ihs_id', $personColumns)) {
            $doctorColumns['ihs_id'] = $personColumns['ihs_id'];
        }

        if (array_key_exists('is_active', $professionalInput) && $professionalInput['is_active'] !== null) {
            $doctorColumns['status'] = ActiveFlag::fromBool((bool) $professionalInput['is_active'])->value;
        }

        return [
            'employee_id' => isset($validated['employee_id']) ? (int) $validated['employee_id'] : null,
            'person' => $personColumns,
            'doctor' => $doctorColumns,
            'remove_signature' => (bool) ($validated['remove_signature'] ?? false),
        ];
    }
}
