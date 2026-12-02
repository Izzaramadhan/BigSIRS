<?php

namespace App\Http\Requests\MasterData;

use App\Support\SimrsRegionConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class ProvinceFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 255;

    public const int CODE_MAX_LENGTH = 50;

    protected function prepareForValidation(): void
    {
        $payload = [];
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

    protected function targetProvinceId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $connection = SimrsRegionConnection::forTable('ref_provinsi');

        return [
            'name' => [
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_provinsi',
                    column: 'nama',
                    message: 'Nama provinsi sudah digunakan.',
                    ignoreId: $this->targetProvinceId(),
                    caseInsensitive: true,
                    connection: $connection,
                ),
            ],
            'code' => ['nullable', 'string', 'max:'.self::CODE_MAX_LENGTH],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
