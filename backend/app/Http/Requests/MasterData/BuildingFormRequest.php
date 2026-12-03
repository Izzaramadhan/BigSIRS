<?php

namespace App\Http\Requests\MasterData;

use App\Models\User;
use App\Support\SimrsFacilityConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class BuildingFormRequest extends FacilityFormRequest
{
    public const int NAME_MAX_LENGTH = 100;

    protected function requiredMenuPermission(): string
    {
        return User::MENU_MASTER_DATA_BUILDINGS;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => $this->normalizeInlineText($this->input('name')),
            'description' => $this->normalizeNullableText($this->input('description')),
        ]);
    }

    protected function targetBuildingId(): mixed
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
                'bail',
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_gedung',
                    column: 'nama',
                    message: 'Nama gedung sudah digunakan.',
                    ignoreId: $this->targetBuildingId(),
                    caseInsensitive: true,
                    connection: SimrsFacilityConnection::name(),
                ),
            ],
            'description' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama gedung wajib diisi.',
            'name.string' => 'Nama gedung harus berupa teks.',
            'name.max' => 'Nama gedung maksimal '.self::NAME_MAX_LENGTH.' karakter.',
            'description.string' => 'Deskripsi gedung harus berupa teks.',
        ];
    }

    /**
     * @return array{nama: string, deskripsi: ?string}
     */
    public function toColumns(): array
    {
        $validated = $this->validated();

        return [
            'nama' => (string) $validated['name'],
            'deskripsi' => isset($validated['description']) && is_string($validated['description'])
                ? $validated['description']
                : null,
        ];
    }
}
