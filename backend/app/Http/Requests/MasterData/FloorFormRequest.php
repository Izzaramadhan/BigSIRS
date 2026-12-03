<?php

namespace App\Http\Requests\MasterData;

use App\Models\User;
use App\Support\SimrsFacilityConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class FloorFormRequest extends FacilityFormRequest
{
    public const int NAME_MAX_LENGTH = 100;

    protected function requiredMenuPermission(): string
    {
        return User::MENU_MASTER_DATA_FLOORS;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'building_id' => $this->normalizeIdentifier($this->input('building_id')),
            'name' => $this->normalizeInlineText($this->input('name')),
            'description' => $this->normalizeNullableText($this->input('description')),
        ]);
    }

    protected function targetFloorId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $buildingId = is_int($this->input('building_id')) ? $this->input('building_id') : null;
        $connection = SimrsFacilityConnection::name();

        return [
            'building_id' => [
                'bail',
                'required',
                'integer',
                SimrsRule::exists(
                    table: 'ref_gedung',
                    column: 'id',
                    message: 'Gedung yang dipilih tidak valid atau sudah dihapus.',
                    connection: $connection,
                ),
            ],
            'name' => [
                'bail',
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_lantai',
                    column: 'nama',
                    message: 'Nama lantai sudah digunakan pada gedung yang dipilih.',
                    scopeColumn: 'id_gedung',
                    scopeValue: $buildingId,
                    ignoreId: $this->targetFloorId(),
                    caseInsensitive: true,
                    connection: $connection,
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
            'building_id.required' => 'Gedung wajib dipilih.',
            'building_id.integer' => 'Pilihan gedung tidak valid.',
            'name.required' => 'Nama lantai wajib diisi.',
            'name.string' => 'Nama lantai harus berupa teks.',
            'name.max' => 'Nama lantai maksimal '.self::NAME_MAX_LENGTH.' karakter.',
            'description.string' => 'Deskripsi lantai harus berupa teks.',
        ];
    }

    /**
     * @return array{id_gedung: int, nama: string, deskripsi: ?string}
     */
    public function toColumns(): array
    {
        $validated = $this->validated();

        return [
            'id_gedung' => (int) $validated['building_id'],
            'nama' => (string) $validated['name'],
            'deskripsi' => isset($validated['description']) && is_string($validated['description'])
                ? $validated['description']
                : null,
        ];
    }
}
