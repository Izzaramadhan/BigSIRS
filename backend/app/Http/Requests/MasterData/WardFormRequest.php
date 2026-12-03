<?php

namespace App\Http\Requests\MasterData;

use App\Models\MasterData\Building;
use App\Models\MasterData\Floor;
use App\Models\User;
use App\Support\SimrsFacilityConnection;
use App\Support\SimrsRule;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class WardFormRequest extends FacilityFormRequest
{
    public const int CODE_MAX_LENGTH = 10;

    public const int NAME_MAX_LENGTH = 100;

    protected function requiredMenuPermission(): string
    {
        return User::MENU_MASTER_DATA_WARDS;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'floor_id' => $this->normalizeIdentifier($this->input('floor_id')),
            'code' => $this->normalizeNullableInlineText($this->input('code')),
            'name' => $this->normalizeInlineText($this->input('name')),
            'description' => $this->normalizeNullableText($this->input('description')),
        ]);
    }

    protected function targetWardId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $floorId = is_int($this->input('floor_id')) ? $this->input('floor_id') : null;
        $connection = SimrsFacilityConnection::name();

        return [
            'floor_id' => [
                'bail',
                'required',
                'integer',
                SimrsRule::exists(
                    table: 'ref_lantai',
                    column: 'id',
                    message: 'Lantai yang dipilih tidak valid atau sudah dihapus.',
                    connection: $connection,
                ),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $floor = Floor::with('building')->find($value);
                    if (! $floor instanceof Floor) {
                        return;
                    }

                    $building = $floor->getRelationValue('building');
                    if (! $building instanceof Building || $building->trashed()) {
                        $fail('Lantai yang dipilih harus memiliki relasi Gedung yang valid.');
                    }
                },
            ],
            'code' => ['nullable', 'string', 'max:'.self::CODE_MAX_LENGTH],
            'name' => [
                'bail',
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_bangsal',
                    column: 'nama',
                    message: 'Nama bangsal sudah digunakan pada lantai yang dipilih.',
                    scopeColumn: 'id_lantai',
                    scopeValue: $floorId,
                    ignoreId: $this->targetWardId(),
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
            'floor_id.required' => 'Lantai wajib dipilih.',
            'floor_id.integer' => 'Pilihan lantai tidak valid.',
            'code.string' => 'Kode bangsal harus berupa teks.',
            'code.max' => 'Kode bangsal maksimal '.self::CODE_MAX_LENGTH.' karakter.',
            'name.required' => 'Nama bangsal wajib diisi.',
            'name.string' => 'Nama bangsal harus berupa teks.',
            'name.max' => 'Nama bangsal maksimal '.self::NAME_MAX_LENGTH.' karakter.',
            'description.string' => 'Deskripsi bangsal harus berupa teks.',
        ];
    }

    /**
     * @return array{id_lantai: int, kode: ?string, nama: string, deskripsi: ?string}
     */
    public function toColumns(): array
    {
        $validated = $this->validated();

        return [
            'id_lantai' => (int) $validated['floor_id'],
            'kode' => isset($validated['code']) && is_string($validated['code']) ? $validated['code'] : null,
            'nama' => (string) $validated['name'],
            'deskripsi' => isset($validated['description']) && is_string($validated['description'])
                ? $validated['description']
                : null,
        ];
    }
}
