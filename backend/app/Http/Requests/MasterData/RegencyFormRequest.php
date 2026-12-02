<?php

namespace App\Http\Requests\MasterData;

use App\Support\SimrsRegionConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class RegencyFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 255;

    public const int CODE_MAX_LENGTH = 50;

    protected function prepareForValidation(): void
    {
        $payload = [];
        if ($this->has('province_id')) {
            $payload['province_id'] = $this->normalizeIdentifier($this->input('province_id'));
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

    protected function targetRegencyId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $provinceConnection = SimrsRegionConnection::forTable('ref_provinsi');
        $regencyConnection = SimrsRegionConnection::forTable('ref_kabupaten');

        return [
            'province_id' => [
                'required',
                'integer',
                SimrsRule::exists(
                    table: 'ref_provinsi',
                    column: 'id',
                    message: 'Provinsi yang dipilih tidak ditemukan.',
                    connection: $provinceConnection,
                ),
            ],
            'code' => [
                'nullable',
                'string',
                'max:'.self::CODE_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_kabupaten',
                    column: 'kode_kabupaten',
                    message: 'Kode kabupaten/kota sudah digunakan.',
                    ignoreId: $this->targetRegencyId(),
                    caseInsensitive: true,
                    connection: $regencyConnection,
                ),
            ],
            'name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
