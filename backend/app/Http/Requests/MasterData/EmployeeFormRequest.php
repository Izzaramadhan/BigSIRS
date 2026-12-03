<?php

namespace App\Http\Requests\MasterData;

use App\Enums\ActiveFlag;
use App\Models\User;
use App\Support\SimrsBasicDataConnection;
use App\Support\SimrsRegionConnection;
use App\Support\SimrsRule;
use App\Support\SimrsSdmConnection;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

abstract class EmployeeFormRequest extends FacilityFormRequest
{
    public const int CODE_MAX_LENGTH = 50;

    public const int NAME_MAX_LENGTH = 150;

    public const int NATIONAL_ID_MAX_LENGTH = 32;

    protected function requiredMenuPermission(): string
    {
        return User::MENU_MASTER_DATA_EMPLOYEES;
    }

    protected function prepareForValidation(): void
    {
        $regencyId = $this->input('regency_id');
        if ($regencyId === null || $regencyId === '') {
            $regencyId = $this->input('city_id');
        }

        $merge = [
            'name' => $this->normalizeInlineText($this->input('name')),
            'code' => $this->normalizeNullableInlineText($this->input('code')),
            'national_id' => $this->normalizeNullableInlineText($this->input('national_id')),
            'ihs_number' => $this->normalizeNullableInlineText($this->input('ihs_number')),
            'birth_place' => $this->normalizeNullableInlineText($this->input('birth_place')),
            'nationality' => $this->normalizeNullableInlineText($this->input('nationality')),
            'religion' => $this->normalizeNullableInlineText($this->input('religion')),
            'marital_status' => $this->normalizeNullableInlineText($this->input('marital_status')),
            'address' => $this->normalizeNullableText($this->input('address')),
            'postal_code' => $this->normalizeNullableInlineText($this->input('postal_code')),
            'phone' => $this->normalizeNullableInlineText($this->input('phone')),
            'profession' => $this->normalizeNullableInlineText($this->input('profession')),
            'education_id' => $this->normalizeIdentifier($this->input('education_id')),
            'occupation_id' => $this->normalizeIdentifier($this->input('occupation_id')),
            'position_id' => $this->normalizeIdentifier($this->input('position_id')),
            'province_id' => $this->normalizeNullableInlineText($this->input('province_id') !== null ? (string) $this->input('province_id') : null),
            'regency_id' => $this->normalizeNullableInlineText($regencyId !== null ? (string) $regencyId : null),
            'district_id' => $this->normalizeNullableInlineText($this->input('district_id') !== null ? (string) $this->input('district_id') : null),
            'village_id' => $this->normalizeNullableInlineText($this->input('village_id') !== null ? (string) $this->input('village_id') : null),
        ];

        $rawGender = $this->input('gender');
        if (is_string($rawGender)) {
            $trimmed = strtoupper(trim($rawGender));
            $merge['gender'] = $trimmed === '' ? null : $trimmed;
        }

        $rawBloodType = $this->input('blood_type');
        if (is_string($rawBloodType) && trim($rawBloodType) === '') {
            $merge['blood_type'] = null;
        }

        if ($this->has('is_active') && ! is_bool($this->input('is_active'))) {
            $parsed = filter_var($this->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $merge['is_active'] = $parsed;
            }
        }

        if ($this->has('remove_signature') && ! is_bool($this->input('remove_signature'))) {
            $parsed = filter_var($this->input('remove_signature'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $merge['remove_signature'] = $parsed;
            }
        }

        $this->merge($merge);
    }

    protected function targetEmployeeId(): mixed
    {
        return null;
    }

    protected function targetMpiId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $employeeId = $this->targetEmployeeId();
        $mpiId = $this->targetMpiId();
        $sdmConnection = SimrsSdmConnection::forTable('ref_pegawai');

        return [
            'code' => [
                'nullable',
                'string',
                'max:'.self::CODE_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_pegawai',
                    column: 'nip',
                    message: 'Kode / NIP pegawai sudah digunakan.',
                    ignoreId: $employeeId,
                    caseInsensitive: true,
                    connection: $sdmConnection,
                    checkDeletedMarker: false,
                    activeStatus: ActiveFlag::Active->value,
                ),
            ],
            'national_id' => [
                'nullable',
                'string',
                'max:'.self::NATIONAL_ID_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'master_person_index',
                    column: 'no_ktp',
                    message: 'NIK sudah terdaftar pada data pegawai/person lain.',
                    ignoreId: $mpiId,
                    caseInsensitive: false,
                    connection: $sdmConnection,
                ),
            ],
            'ihs_number' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['nullable', 'date'],
            'gender' => ['nullable', Rule::in(['L', 'P'])],
            'nationality' => ['nullable', 'string', 'max:50'],
            'blood_type' => ['nullable', Rule::in(['A', 'B', 'AB', 'O', '-', 'Unknown'])],
            'allergies' => ['nullable', 'string'],
            'religion' => ['nullable', 'string', 'max:50'],
            'marital_status' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'postal_code' => ['nullable', 'string', 'max:50'],
            'province_id' => [
                'nullable',
                'string',
                'max:20',
                SimrsRule::exists('ref_provinsi', 'id', 'Pilihan provinsi tidak valid.', connection: SimrsRegionConnection::forTable('ref_provinsi')),
            ],
            'regency_id' => [
                'nullable',
                'string',
                'max:20',
                SimrsRule::exists('ref_kabupaten', 'id', 'Pilihan kabupaten/kota tidak valid.', connection: SimrsRegionConnection::forTable('ref_kabupaten')),
            ],
            'district_id' => [
                'nullable',
                'string',
                'max:20',
                SimrsRule::exists('ref_kecamatan', 'id', 'Pilihan kecamatan tidak valid.', connection: SimrsRegionConnection::forTable('ref_kecamatan')),
            ],
            'village_id' => [
                'nullable',
                'string',
                'max:20',
                SimrsRule::exists('ref_kelurahan', 'id', 'Pilihan kelurahan/desa tidak valid.', connection: SimrsRegionConnection::forTable('ref_kelurahan')),
            ],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:100'],
            'education_id' => [
                'nullable',
                'integer',
                SimrsRule::exists('ref_pendidikan', 'id', 'Pilihan pendidikan tidak valid.', connection: SimrsBasicDataConnection::forTable('ref_pendidikan')),
            ],
            'occupation_id' => [
                'nullable',
                'integer',
                SimrsRule::exists('ref_pekerjaan', 'id', 'Pilihan pekerjaan tidak valid.', connection: SimrsBasicDataConnection::forTable('ref_pekerjaan')),
            ],
            'position_id' => [
                'nullable',
                'integer',
                SimrsRule::exists('ref_jabatan', 'id', 'Pilihan jabatan tidak valid.', connection: SimrsBasicDataConnection::forTable('ref_jabatan')),
            ],
            'profession' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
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
            'name.required' => 'Nama pegawai wajib diisi.',
            'signature.image' => 'File tanda tangan harus berupa gambar.',
            'signature.mimes' => 'Format tanda tangan harus berupa jpeg, png, atau jpg.',
            'signature.max' => 'Ukuran tanda tangan maksimal 2MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama pegawai',
            'signature' => 'tanda tangan',
        ];
    }

    /**
     * Pisahkan atribut tabel `master_person_index` dan `ref_pegawai` secara eksplisit.
     *
     * @return array{person: array<string, mixed>, employee: array<string, mixed>, profession: ?string, remove_signature: bool}
     */
    public function toPayloads(): array
    {
        $validated = $this->validated();

        $bloodType = $validated['blood_type'] ?? null;
        if ($bloodType === 'Unknown') {
            $bloodType = '-';
        }

        $person = [
            'nama' => (string) $validated['name'],
            'no_ktp' => $validated['national_id'] ?? null,
            'ihs_id' => $validated['ihs_number'] ?? null,
            'tempat_lahir' => $validated['birth_place'] ?? null,
            'tgl_lahir' => $validated['birth_date'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'kebangsaan' => $validated['nationality'] ?? null,
            'gol_darah' => $bloodType,
            'alergi_lainnya' => $validated['allergies'] ?? null,
            'agama' => $validated['religion'] ?? null,
            'status_perkawinan' => $validated['marital_status'] ?? null,
            'alamat' => $validated['address'] ?? null,
            'kode_pos' => $validated['postal_code'] ?? null,
            'id_provinsi' => $validated['province_id'] ?? null,
            'id_kabupaten' => $validated['regency_id'] ?? null,
            'id_kecamatan' => $validated['district_id'] ?? null,
            'id_kelurahan' => $validated['village_id'] ?? null,
            'no_hp' => (string) ($validated['phone'] ?? ''),
            'email' => $validated['email'] ?? null,
            'id_pendidikan' => $validated['education_id'] ?? null,
            'id_pekerjaan' => $validated['occupation_id'] ?? null,
        ];

        $isActive = array_key_exists('is_active', $validated) && $validated['is_active'] !== null
            ? (bool) $validated['is_active']
            : true;

        $employee = [
            'nip' => $validated['code'] ?? null,
            'id_jabatan' => $validated['position_id'] ?? null,
            'status' => ActiveFlag::fromBool($isActive)->value,
        ];

        return [
            'person' => $person,
            'employee' => $employee,
            'profession' => $validated['profession'] ?? null,
            'remove_signature' => (bool) ($validated['remove_signature'] ?? false),
        ];
    }
}
