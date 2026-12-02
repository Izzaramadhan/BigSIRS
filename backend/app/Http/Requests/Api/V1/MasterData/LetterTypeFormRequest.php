<?php

namespace App\Http\Requests\Api\V1\MasterData;

use App\Http\Requests\MasterData\SimrsMasterFormRequest;
use App\Models\LetterType;
use App\Support\SimrsBasicDataConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

abstract class LetterTypeFormRequest extends SimrsMasterFormRequest
{
    public const int NAME_MAX_LENGTH = 50;

    public const int DESCRIPTION_MAX_LENGTH = 255;

    public const int RESOURCE_MAX_LENGTH = 255;

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $id = $this->targetLetterTypeId();
        if ($id === null) {
            return $user->can('create', LetterType::class);
        }

        $routeParam = $this->route('letter_type');
        $letterType = $routeParam instanceof LetterType
            ? $routeParam
            : LetterType::findOrFail($id);

        return $user->can('update', $letterType);
    }

    protected function prepareForValidation(): void
    {
        $payload = [];
        if ($this->has('name')) {
            $payload['name'] = $this->normalizeInlineText($this->input('name'));
        }
        if ($this->has('description')) {
            $payload['description'] = $this->normalizeNullableText($this->input('description'));
        }
        if ($this->has('legacy_resource')) {
            $payload['legacy_resource'] = $this->normalizeNullableInlineText($this->input('legacy_resource'));
        }
        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    protected function targetLetterTypeId(): mixed
    {
        $param = $this->route('letter_type');
        if ($param === null) {
            return null;
        }

        return $param instanceof Model ? $param->getKey() : $param;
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
                    table: 'ref_jenis_surat',
                    column: 'nama',
                    message: 'Nama surat sudah digunakan.',
                    ignoreId: $this->targetLetterTypeId(),
                    caseInsensitive: true,
                    connection: SimrsBasicDataConnection::forTable('ref_jenis_surat'),
                ),
            ],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX_LENGTH],
            'legacy_resource' => ['nullable', 'string', 'max:'.self::RESOURCE_MAX_LENGTH],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama surat wajib diisi.',
            'name.string' => 'Nama surat harus berupa teks.',
            'name.max' => 'Nama surat maksimal '.self::NAME_MAX_LENGTH.' karakter.',
            'name.unique' => 'Nama surat sudah digunakan.',
            'legacy_resource.string' => 'Resource harus berupa teks.',
            'legacy_resource.max' => 'Resource maksimal '.self::RESOURCE_MAX_LENGTH.' karakter.',
            'is_active.boolean' => 'Status harus berupa true atau false.',
        ];
    }
}
