<?php

namespace App\Http\Requests\MasterData;

use App\Support\SimrsBasicDataConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class FollowUpHandlingFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 250;

    public const int CODE_MAX_LENGTH = 10;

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

    protected function targetFollowUpHandlingId(): mixed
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
                    table: 'ref_penanganan_lanjutan',
                    column: 'nama',
                    message: 'Nama penanganan lanjutan sudah digunakan.',
                    ignoreId: $this->targetFollowUpHandlingId(),
                    caseInsensitive: true,
                    connection: SimrsBasicDataConnection::forTable('ref_penanganan_lanjutan'),
                ),
            ],
            'code' => ['nullable', 'string', 'max:'.self::CODE_MAX_LENGTH],
            'is_active' => ['nullable', 'boolean'],
            'inacbg_code' => ['nullable', 'integer'],
        ];
    }
}
