<?php

namespace App\Http\Requests\MasterData;

use App\Support\SimrsRegionConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class VillageFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 255;

    public const int CODE_MAX_LENGTH = 50;

    protected function prepareForValidation(): void
    {
        $payload = [];
        if ($this->has('district_id')) {
            $payload['district_id'] = $this->normalizeStringIdentifier($this->input('district_id'));
        }
        if ($this->has('name')) {
            $payload['name'] = $this->normalizeInlineText($this->input('name'));
        }
        if ($this->has('code')) {
            $payload['code'] = $this->normalizeNullableInlineText($this->input('code'));
        }
        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    protected function targetVillageId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $districtConnection = SimrsRegionConnection::forTable('ref_kecamatan');
        $villageConnection = SimrsRegionConnection::forTable('ref_kelurahan');
        $districtId = $this->normalizeStringIdentifier($this->input('district_id'));
        $villageId = $this->targetVillageId();

        return [
            'district_id' => [
                'required',
                'string',
                'max:20',
                SimrsRule::exists(
                    table: 'ref_kecamatan',
                    column: 'id',
                    message: 'Kecamatan yang dipilih tidak ditemukan.',
                    connection: $districtConnection,
                ),
            ],
            'code' => [
                'nullable',
                'string',
                'max:'.self::CODE_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_kelurahan',
                    column: 'kode_kelurahan',
                    message: 'Kode kelurahan/desa sudah digunakan.',
                    ignoreId: $villageId,
                    caseInsensitive: true,
                    connection: $villageConnection,
                ),
            ],
            'name' => [
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_kelurahan',
                    column: 'nama',
                    message: 'Nama kelurahan/desa sudah digunakan pada kecamatan ini.',
                    scopeColumn: 'id_kecamatan',
                    scopeValue: $districtId,
                    ignoreId: $villageId,
                    caseInsensitive: true,
                    connection: $villageConnection,
                ),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
