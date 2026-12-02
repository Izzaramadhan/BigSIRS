<?php

namespace App\Http\Requests\MasterData;

use App\Support\SimrsBasicDataConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class OccupationFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 50;

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge([
                'name' => $this->normalizeInlineText($this->input('name')),
            ]);
        }
    }

    protected function targetOccupationId(): mixed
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
                    table: 'ref_pekerjaan',
                    column: 'pekerjaan',
                    message: 'Nama Pekerjaan sudah digunakan.',
                    ignoreId: $this->targetOccupationId(),
                    caseInsensitive: true,
                    connection: SimrsBasicDataConnection::forTable('ref_pekerjaan'),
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
            'name.unique' => 'Nama Pekerjaan sudah digunakan.',
        ];
    }
}
