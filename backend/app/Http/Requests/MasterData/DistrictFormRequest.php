<?php

namespace App\Http\Requests\MasterData;

use App\Support\SimrsRegionConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class DistrictFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 255;

    public const int CODE_MAX_LENGTH = 50;

    protected function prepareForValidation(): void
    {
        $payload = [];
        if ($this->has('regency_id')) {
            $payload['regency_id'] = $this->normalizeStringIdentifier($this->input('regency_id'));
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

    protected function targetDistrictId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $regencyConnection = SimrsRegionConnection::forTable('ref_kabupaten');
        $districtConnection = SimrsRegionConnection::forTable('ref_kecamatan');
        $regencyId = $this->normalizeStringIdentifier($this->input('regency_id'));
        $districtId = $this->targetDistrictId();

        return [
            'regency_id' => [
                'required',
                'string',
                'max:20',
                SimrsRule::exists(
                    table: 'ref_kabupaten',
                    column: 'id',
                    message: 'Kabupaten/Kota yang dipilih tidak ditemukan.',
                    connection: $regencyConnection,
                ),
            ],
            'code' => [
                'nullable',
                'string',
                'max:'.self::CODE_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_kecamatan',
                    column: 'kode_kecamatan',
                    message: 'Kode kecamatan sudah digunakan.',
                    ignoreId: $districtId,
                    caseInsensitive: true,
                    connection: $districtConnection,
                ),
            ],
            'name' => [
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_kecamatan',
                    column: 'nama',
                    message: 'Nama kecamatan sudah digunakan pada kabupaten/kota ini.',
                    scopeColumn: 'id_kabupaten',
                    scopeValue: $regencyId,
                    ignoreId: $districtId,
                    caseInsensitive: true,
                    connection: $districtConnection,
                ),
            ],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
