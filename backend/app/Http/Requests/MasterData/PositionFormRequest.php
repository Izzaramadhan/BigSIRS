<?php

namespace App\Http\Requests\MasterData;

use App\Support\SimrsBasicDataConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class PositionFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 50;

    public const int DESCRIPTION_MAX_LENGTH = 50;

    public const int CODE_MAX_LENGTH = 20;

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

    protected function targetPositionId(): mixed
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
                    table: 'ref_jabatan',
                    column: 'jabatan',
                    message: 'Nama jabatan sudah digunakan.',
                    ignoreId: $this->targetPositionId(),
                    caseInsensitive: true,
                    connection: SimrsBasicDataConnection::forTable('ref_jabatan'),
                ),
            ],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX_LENGTH],
            'code' => ['nullable', 'string', 'max:'.self::CODE_MAX_LENGTH],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
