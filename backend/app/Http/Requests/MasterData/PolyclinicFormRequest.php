<?php

namespace App\Http\Requests\MasterData;

use App\Enums\ActiveFlag;
use App\Enums\ServiceType;
use App\Models\User;
use App\Support\LegacyAccess;
use App\Support\SimrsRule;
use App\Support\SimrsSdmConnection;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

abstract class PolyclinicFormRequest extends FacilityFormRequest
{
    public const int CODE_MAX_LENGTH = 50;

    public const int NAME_MAX_LENGTH = 100;

    public const int DESCRIPTION_MAX_LENGTH = 500;

    protected function requiredMenuPermission(): string
    {
        return User::MENU_MASTER_DATA_POLYCLINICS;
    }

    protected function prepareForValidation(): void
    {
        $rawCode = $this->input('code');
        $normalizedCode = is_string($rawCode) ? strtoupper(trim($rawCode)) : $rawCode;
        if ($normalizedCode === '') {
            $normalizedCode = null;
        }

        $bpjsCode = $this->normalizeNullableInlineText($this->input('bpjs_code'));
        $satusehatCode = $this->normalizeNullableInlineText($this->input('satusehat_code'));

        $this->merge([
            'code' => $normalizedCode,
            'name' => $this->normalizeInlineText($this->input('name')),
            'description' => $this->normalizeNullableText($this->input('description')),
            'parent_id' => $this->normalizeIdentifier($this->input('parent_id')),
            'warehouse_id' => $this->normalizeIdentifier($this->input('warehouse_id')),
            'bpjs_code' => $bpjsCode,
            'satusehat_code' => $satusehatCode,
        ]);
    }

    protected function targetPolyclinicId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $polyclinicId = $this->targetPolyclinicId();
        $connection = SimrsSdmConnection::forTable('ref_poliklinik');

        $parentRules = [
            'nullable',
            'integer',
            SimrsRule::exists('ref_poliklinik', 'id', 'Poliklinik induk tidak ditemukan.', connection: $connection),
        ];
        if ($polyclinicId !== null && $polyclinicId !== '') {
            $parentRules[] = Rule::notIn([(int) $polyclinicId]);
        }

        $warehouseRule = SimrsSdmConnection::isUsingLegacyFor('ref_poliklinik') && LegacyAccess::isAvailable('ref_gudang')
            ? SimrsRule::exists('ref_gudang', 'id', 'Gudang yang dipilih tidak valid.', connection: 'legacy')
            : Rule::exists('warehouses', 'id')->whereNull('deleted_at');

        return [
            'code' => [
                'bail',
                'required',
                'string',
                'max:'.self::CODE_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_poliklinik',
                    column: 'kode',
                    message: 'Kode poliklinik sudah digunakan.',
                    ignoreId: $polyclinicId,
                    caseInsensitive: true,
                    connection: $connection,
                ),
            ],
            'name' => [
                'bail',
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
            ],
            'service_type' => [
                'bail',
                'required',
                'string',
                Rule::in(ServiceType::values()),
            ],
            'description' => [
                'nullable',
                'string',
                'max:'.self::DESCRIPTION_MAX_LENGTH,
            ],
            'parent_id' => $parentRules,
            'warehouse_id' => ['nullable', 'integer', $warehouseRule],
            'is_visible' => ['nullable', 'boolean'],
            'is_online_visible' => ['nullable', 'boolean'],
            'quota' => ['nullable', 'integer', 'min:0'],
            'jkn_quota' => ['nullable', 'integer', 'min:0'],
            'bpjs_code' => ['nullable', 'string', 'max:50'],
            'satusehat_code' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Kode poliklinik wajib diisi.',
            'code.max' => 'Kode poliklinik maksimal '.self::CODE_MAX_LENGTH.' karakter.',
            'name.required' => 'Nama poliklinik wajib diisi.',
            'service_type.required' => 'Jenis layanan wajib dipilih.',
            'service_type.in' => 'Jenis layanan tidak valid.',
            'parent_id.not_in' => 'Poliklinik tidak dapat menjadi induk bagi dirinya sendiri.',
            'quota.min' => 'Kuota pasien minimal 0.',
            'jkn_quota.min' => 'Kuota JKN minimal 0.',
            'bpjs_code.max' => 'Kode BPJS maksimal 50 karakter.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toColumns(): array
    {
        $validated = $this->validated();
        $warehouseId = isset($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null;

        $columns = [
            'kode' => (string) $validated['code'],
            'nama' => (string) $validated['name'],
            'jenis' => (string) $validated['service_type'],
            'deskripsi' => $validated['description'] ?? null,
            'id_gudang' => $warehouseId,
            'status_gudang' => $warehouseId !== null ? ActiveFlag::Active->value : ActiveFlag::Inactive->value,
            'kode_bpjs' => $validated['bpjs_code'] ?? null,
            'fhir_resource_id' => $validated['satusehat_code'] ?? null,
        ];

        if (array_key_exists('is_visible', $validated) && $validated['is_visible'] !== null) {
            $columns['tampil'] = ActiveFlag::fromBool((bool) $validated['is_visible'])->value;
            $columns['tampil_antrian'] = (bool) $validated['is_visible'] ? 1 : 0;
        } elseif (! $this->isMethod('put') && ! $this->isMethod('patch')) {
            $columns['tampil'] = ActiveFlag::Active->value;
            $columns['tampil_antrian'] = 1;
        }

        if (array_key_exists('is_online_visible', $validated) && $validated['is_online_visible'] !== null) {
            $columns['tampil_online'] = ActiveFlag::fromBool((bool) $validated['is_online_visible'])->value;
        } elseif (! $this->isMethod('put') && ! $this->isMethod('patch')) {
            $columns['tampil_online'] = ActiveFlag::Active->value;
        }

        if (array_key_exists('quota', $validated) && $validated['quota'] !== null) {
            $columns['kuota'] = (int) $validated['quota'];
        } elseif (! $this->isMethod('put') && ! $this->isMethod('patch')) {
            $columns['kuota'] = 0;
        }

        if (array_key_exists('jkn_quota', $validated) && $validated['jkn_quota'] !== null) {
            $columns['kuota_jkn'] = (int) $validated['jkn_quota'];
        } elseif (! $this->isMethod('put') && ! $this->isMethod('patch')) {
            $columns['kuota_jkn'] = 0;
        }

        if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
            $columns['status'] = ActiveFlag::fromBool((bool) $validated['is_active'])->value;
        }

        return $columns;
    }
}
