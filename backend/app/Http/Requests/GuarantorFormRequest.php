<?php

namespace App\Http\Requests;

use App\Enums\GuarantorType;
use App\Http\Requests\MasterData\SimrsMasterFormRequest;
use App\Support\SimrsBasicDataConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

abstract class GuarantorFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 50;

    public const int CODE_MAX_LENGTH = 50;

    public const int INACBG_ID_MAX_LENGTH = 10;

    protected function prepareForValidation(): void
    {
        $payload = [];
        if ($this->has('code')) {
            $normalizedCode = $this->normalizeNullableInlineText($this->input('code'));
            $payload['code'] = $normalizedCode !== null ? strtoupper($normalizedCode) : null;
        }
        if ($this->has('name')) {
            $payload['name'] = $this->normalizeInlineText($this->input('name'));
        }
        if ($this->has('inacbg_id')) {
            $payload['inacbg_id'] = $this->normalizeNullableInlineText($this->input('inacbg_id'));
        }
        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    protected function targetGuarantorId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isUpdate = $this->targetGuarantorId() !== null;
        $connection = SimrsBasicDataConnection::forTable('ref_jenis_asuransi');

        return [
            'code' => [
                $isUpdate ? 'sometimes' : 'nullable',
                ...($isUpdate ? ['required'] : []),
                'string',
                'max:'.self::CODE_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_jenis_asuransi',
                    column: 'kode',
                    message: 'Kode jenis jaminan sudah digunakan.',
                    ignoreId: $this->targetGuarantorId(),
                    caseInsensitive: true,
                    connection: $connection,
                ),
            ],
            'name' => [$isUpdate ? 'sometimes' : 'required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'type' => [$isUpdate ? 'sometimes' : 'nullable', Rule::enum(GuarantorType::class)],
            'is_active' => ['boolean'],
            'is_government' => ['boolean'],
            'inacbg_id' => ['nullable', 'string', 'max:'.self::INACBG_ID_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.max' => 'Nama jenis jaminan tidak boleh lebih dari '.self::NAME_MAX_LENGTH.' karakter.',
            'code.max' => 'Kode jenis jaminan tidak boleh lebih dari '.self::CODE_MAX_LENGTH.' karakter.',
            'inacbg_id.max' => 'ID INA-CBG tidak boleh lebih dari '.self::INACBG_ID_MAX_LENGTH.' karakter.',
        ];
    }
}
