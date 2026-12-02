<?php

namespace App\Http\Requests\Api\V1\MasterData;

use App\Http\Requests\MasterData\SimrsMasterFormRequest;
use App\Support\SimrsBasicDataConnection;
use App\Support\SimrsRule;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class ActivityTypeFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 100;

    public const int TYPE_MAX_LENGTH = 255;

    protected function prepareForValidation(): void
    {
        $payload = [];
        if ($this->has('name')) {
            $payload['name'] = $this->normalizeInlineText($this->input('name'));
        }
        if ($this->has('parent_id')) {
            $payload['parent_id'] = $this->normalizeIdentifier($this->input('parent_id'));
        }
        if ($this->has('type')) {
            $payload['type'] = $this->normalizeNullableInlineText($this->input('type'));
        }
        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    protected function targetActivityTypeId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $id = $this->targetActivityTypeId();
        $connection = SimrsBasicDataConnection::forTable('ref_jenis_kegiatan');

        $parentRules = [
            'nullable',
            'integer',
            SimrsRule::exists(
                table: 'ref_jenis_kegiatan',
                column: 'id',
                message: 'Induk jenis kegiatan tidak ditemukan atau sudah dihapus.',
                connection: $connection,
            ),
        ];

        if ($id !== null) {
            $parentRules[] = static function (string $attribute, mixed $value, Closure $fail) use ($id): void {
                if ((int) $value === (int) $id) {
                    $fail('Jenis kegiatan tidak boleh menjadi induk untuk dirinya sendiri.');
                }
            };
        }

        return [
            'name' => [
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_jenis_kegiatan',
                    column: 'nama',
                    message: 'Nama jenis kegiatan sudah digunakan.',
                    ignoreId: $id,
                    caseInsensitive: true,
                    connection: $connection,
                ),
            ],
            'parent_id' => $parentRules,
            'type' => ['nullable', 'string', 'max:'.self::TYPE_MAX_LENGTH],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama jenis kegiatan wajib diisi.',
            'name.unique' => 'Nama jenis kegiatan sudah digunakan.',
            'name.max' => 'Nama jenis kegiatan tidak boleh lebih dari '.self::NAME_MAX_LENGTH.' karakter.',
            'parent_id.exists' => 'Induk jenis kegiatan tidak ditemukan atau sudah dihapus.',
        ];
    }
}
