<?php

namespace App\Http\Requests\Api\V1\MasterData;

use App\Http\Requests\MasterData\SimrsMasterFormRequest;
use App\Support\SimrsBasicDataConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class DietTypeFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 50;

    public const int DESCRIPTION_MAX_LENGTH = 255;

    protected function prepareForValidation(): void
    {
        $payload = [];
        if ($this->has('name')) {
            $payload['name'] = $this->normalizeInlineText($this->input('name'));
        }
        if ($this->has('description')) {
            $payload['description'] = $this->normalizeNullableText($this->input('description'));
        }
        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    protected function targetDietTypeId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_jenis_diet',
                    column: 'nama',
                    message: 'Nama asuhan gizi sudah digunakan.',
                    ignoreId: $this->targetDietTypeId(),
                    caseInsensitive: true,
                    connection: SimrsBasicDataConnection::forTable('ref_jenis_diet'),
                ),
            ],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX_LENGTH],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama asuhan gizi wajib diisi.',
            'name.unique' => 'Nama asuhan gizi sudah digunakan.',
            'name.max' => 'Nama asuhan gizi tidak boleh lebih dari '.self::NAME_MAX_LENGTH.' karakter.',
            'description.max' => 'Deskripsi tidak boleh lebih dari '.self::DESCRIPTION_MAX_LENGTH.' karakter.',
        ];
    }
}
