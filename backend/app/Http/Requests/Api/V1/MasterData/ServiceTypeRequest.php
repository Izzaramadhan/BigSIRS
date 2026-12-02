<?php

namespace App\Http\Requests\Api\V1\MasterData;

use App\Http\Requests\MasterData\SimrsMasterFormRequest;
use App\Support\SimrsBasicDataConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

class ServiceTypeRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 45;

    public const int TYPE_MAX_LENGTH = 10;

    protected function prepareForValidation(): void
    {
        $payload = [];
        if ($this->has('name')) {
            $payload['name'] = $this->normalizeInlineText($this->input('name'));
        }
        if ($this->has('type')) {
            $payload['type'] = $this->normalizeNullableInlineText($this->input('type'));
        }
        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $routeParam = $this->route('service_type');
        $id = $routeParam instanceof Model ? $routeParam->getKey() : $routeParam;

        return [
            'name' => [
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_jenis_layanan',
                    column: 'nama',
                    message: 'Nama jenis layanan sudah terdaftar.',
                    ignoreId: $id,
                    caseInsensitive: true,
                    connection: SimrsBasicDataConnection::forTable('ref_jenis_layanan'),
                ),
            ],
            'type' => ['nullable', 'string', 'max:'.self::TYPE_MAX_LENGTH],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama jenis layanan wajib diisi.',
            'name.max' => 'Nama jenis layanan maksimal '.self::NAME_MAX_LENGTH.' karakter.',
            'name.unique' => 'Nama jenis layanan sudah terdaftar.',
            'is_active.boolean' => 'Status aktif harus berupa boolean.',
        ];
    }
}
