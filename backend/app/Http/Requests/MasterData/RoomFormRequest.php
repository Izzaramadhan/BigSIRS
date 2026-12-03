<?php

namespace App\Http\Requests\MasterData;

use App\Models\MasterData\Building;
use App\Models\MasterData\Floor;
use App\Models\MasterData\Ward;
use App\Models\User;
use App\Support\SimrsFacilityConnection;
use App\Support\SimrsRule;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class RoomFormRequest extends FacilityFormRequest
{
    public const int CODE_MAX_LENGTH = 10;

    public const int NAME_MAX_LENGTH = 100;

    protected function requiredMenuPermission(): string
    {
        return User::MENU_MASTER_DATA_ROOMS;
    }

    protected function prepareForValidation(): void
    {
        $wardId = $this->normalizeIdentifier($this->input('ward_id'));
        $roomClassId = $this->input('room_class_id');
        if ($roomClassId === null || $roomClassId === '') {
            $roomClassId = $this->input('class_id');
        }
        $normalizedRoomClassId = $this->normalizeIdentifier($roomClassId);

        $this->merge([
            'ward_id' => $wardId,
            'room_class_id' => $normalizedRoomClassId,
            'class_id' => $normalizedRoomClassId,
            'code' => $this->normalizeNullableInlineText($this->input('code')),
            'name' => $this->normalizeInlineText($this->input('name')),
            'description' => $this->normalizeNullableText($this->input('description')),
        ]);
    }

    protected function targetRoomId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $roomId = $this->targetRoomId();
        $wardId = is_int($this->input('ward_id')) ? $this->input('ward_id') : null;
        $connection = SimrsFacilityConnection::name();

        return [
            'ward_id' => [
                'bail',
                'required',
                'integer',
                SimrsRule::exists('ref_bangsal', 'id', 'Bangsal yang dipilih tidak valid atau sudah dihapus.', connection: $connection),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $ward = Ward::with('floor.building')->find($value);
                    if (! $ward instanceof Ward) {
                        return;
                    }

                    $floor = $ward->getRelationValue('floor');
                    $building = $floor instanceof Floor ? $floor->getRelationValue('building') : null;

                    if (
                        ! $floor instanceof Floor
                        || $floor->trashed()
                        || ! $building instanceof Building
                        || $building->trashed()
                    ) {
                        $fail('Bangsal yang dipilih harus memiliki relasi Lantai dan Gedung yang valid.');
                    }
                },
            ],
            'room_class_id' => [
                'bail',
                'required',
                'integer',
                SimrsRule::exists('ref_kelas', 'id', 'Kelas yang dipilih tidak valid.', connection: $connection),
            ],
            'class_id' => ['nullable', 'integer'],
            'code' => [
                'bail',
                'nullable',
                'string',
                'max:'.self::CODE_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_kamar',
                    column: 'kode',
                    message: 'Kode kamar sudah digunakan.',
                    ignoreId: $roomId,
                    caseInsensitive: true,
                    connection: $connection,
                ),
            ],
            'name' => [
                'bail',
                'required',
                'string',
                'max:'.self::NAME_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_kamar',
                    column: 'nama',
                    message: 'Nama kamar sudah digunakan pada bangsal yang dipilih.',
                    scopeColumn: 'id_bangsal',
                    scopeValue: $wardId,
                    ignoreId: $roomId,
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
            'ward_id.required' => 'Bangsal wajib dipilih.',
            'ward_id.integer' => 'Pilihan bangsal tidak valid.',
            'room_class_id.required' => 'Kelas wajib dipilih.',
            'room_class_id.integer' => 'Kelas yang dipilih tidak valid.',
            'class_id.integer' => 'Kelas yang dipilih tidak valid.',
            'code.string' => 'Kode kamar harus berupa teks.',
            'code.max' => 'Kode kamar maksimal '.self::CODE_MAX_LENGTH.' karakter.',
            'name.required' => 'Nama kamar wajib diisi.',
            'name.string' => 'Nama kamar harus berupa teks.',
            'name.max' => 'Nama kamar maksimal '.self::NAME_MAX_LENGTH.' karakter.',
            'description.string' => 'Deskripsi kamar harus berupa teks.',
        ];
    }

    /**
     * Map validated API input directly into SIMRS `ref_kamar` column names.
     *
     * @return array{id_bangsal: int, id_kelas: int, kode: ?string, nama: string, deskripsi: ?string}
     */
    public function toColumns(): array
    {
        $validated = $this->validated();

        return [
            'id_bangsal' => (int) $validated['ward_id'],
            'id_kelas' => (int) $validated['room_class_id'],
            'kode' => isset($validated['code']) && is_string($validated['code']) ? $validated['code'] : null,
            'nama' => (string) $validated['name'],
            'deskripsi' => isset($validated['description']) && is_string($validated['description'])
                ? $validated['description']
                : null,
        ];
    }
}
