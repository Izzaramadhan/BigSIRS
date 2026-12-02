<?php

namespace App\Http\Requests\MasterData;

use App\Support\SimrsBasicDataConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class EducationFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 50;

    protected function prepareForValidation(): void
    {
        $payload = [];
        if ($this->has('name')) {
            $payload['name'] = $this->normalizeInlineText($this->input('name'));
        }
        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    protected function targetEducationId(): mixed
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
                    table: 'ref_pendidikan',
                    column: 'pendidikan',
                    message: 'Nama Pendidikan sudah digunakan.',
                    ignoreId: $this->targetEducationId(),
                    caseInsensitive: true,
                    connection: SimrsBasicDataConnection::forTable('ref_pendidikan'),
                ),
            ],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'Nama Pendidikan sudah digunakan.',
        ];
    }
}
