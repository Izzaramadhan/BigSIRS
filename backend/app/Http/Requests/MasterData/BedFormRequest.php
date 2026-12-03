<?php

namespace App\Http\Requests\MasterData;

use App\Models\User;
use App\Support\SimrsFacilityConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class BedFormRequest extends FacilityFormRequest
{
    public const int NAME_MAX_LENGTH = 100;

    protected function requiredMenuPermission(): string
    {
        return User::MENU_MASTER_DATA_BEDS;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'room_id' => $this->normalizeIdentifier($this->input('room_id')),
            'name' => $this->normalizeInlineText($this->input('name')),
            'description' => $this->normalizeNullableText($this->input('description')),
        ]);
    }

    protected function targetBedId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $roomId = is_int($this->input('room_id')) ? $this->input('room_id') : null;
        $connection = SimrsFacilityConnection::name();

        return [
            'room_id' => [
                'bail',
                'required',
                'integer',
                SimrsRule::exists(
                    table: 'ref_kamar',
                    column: 'id',
                    message: 'Kamar yang dipilih tidak valid atau sudah dihapus.',
                    connection: $connection,
                ),
            ],
            'name' => [
                'bail',
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_bed',
                    column: 'nama',
                    message: 'Nama bed sudah digunakan pada kamar yang dipilih.',
                    scopeColumn: 'id_kamar',
                    scopeValue: $roomId,
                    ignoreId: $this->targetBedId(),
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
            'room_id.required' => 'Kamar wajib dipilih.',
            'room_id.integer' => 'Pilihan kamar tidak valid.',
            'name.required' => 'Nama bed wajib diisi.',
            'name.string' => 'Nama bed harus berupa teks.',
            'name.max' => 'Nama bed maksimal '.self::NAME_MAX_LENGTH.' karakter.',
            'description.string' => 'Deskripsi bed harus berupa teks.',
        ];
    }

    /**
     * @return array{id_kamar: int, nama: string, deskripsi: ?string}
     */
    public function toColumns(): array
    {
        $validated = $this->validated();

        return [
            'id_kamar' => (int) $validated['room_id'],
            'nama' => (string) $validated['name'],
            'deskripsi' => isset($validated['description']) && is_string($validated['description'])
                ? $validated['description']
                : null,
        ];
    }
}
