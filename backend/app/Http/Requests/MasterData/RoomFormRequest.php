<?php

namespace App\Http\Requests\MasterData;

use App\Models\MasterData\Building;
use App\Models\MasterData\Floor;
use App\Models\MasterData\Ward;
use App\Models\User;
use App\Support\SimrsRule;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

abstract class RoomFormRequest extends FormRequest
{
    public const int CODE_MAX_LENGTH = 10;

    public const int NAME_MAX_LENGTH = 100;

    public function authorize(): bool
    {
        return $this->user()?->hasPermission(User::PERMISSION_MASTER_DATA_WRITE) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $wardId = $this->normalizeIdentifier($this->input('ward_id'));
        $roomClassId = $this->input('room_class_id');
        if ($roomClassId === null || $roomClassId === '') {
            $roomClassId = $this->input('class_id');
        }
        $normalizedRoomClassId = $this->normalizeIdentifier($roomClassId);

        $description = $this->input('description');
        if (is_string($description)) {
            $description = trim($description);
            if ($description === '') {
                $description = null;
            }
        }

        $this->merge([
            'ward_id' => $wardId,
            'room_class_id' => $normalizedRoomClassId,
            'class_id' => $normalizedRoomClassId,
            'code' => $this->normalizeInlineText($this->input('code')),
            'name' => $this->normalizeInlineText($this->input('name')),
            'description' => $description,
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

        return [
            'ward_id' => [
                'bail',
                'required',
                'integer',
                SimrsRule::exists('wards', 'id', 'Bangsal yang dipilih tidak valid atau sudah dihapus.'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $ward = Ward::with('floor.building')->whereNull('deleted_at')->find($value);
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
                SimrsRule::exists('room_classes', 'id', 'Kelas yang dipilih tidak valid.'),
            ],
            'class_id' => ['nullable', 'integer'],
            'code' => [
                'bail',
                'required',
                'string',
                'max:'.self::CODE_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_kamar',
                    column: 'kode',
                    message: 'Kode kamar sudah digunakan.',
                    ignoreId: $roomId,
                    caseInsensitive: true,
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
            'code.required' => 'Kode kamar wajib diisi.',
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
     * @return array{id_bangsal: int, id_kelas: int, kode: string, nama: string, deskripsi: ?string}
     */
    public function toColumns(): array
    {
        $validated = $this->validated();

        return [
            'id_bangsal' => (int) $validated['ward_id'],
            'id_kelas' => (int) $validated['room_class_id'],
            'kode' => (string) $validated['code'],
            'nama' => (string) $validated['name'],
            'deskripsi' => isset($validated['description']) && is_string($validated['description'])
                ? $validated['description']
                : null,
        ];
    }

    private function normalizeIdentifier(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\s*-?\d+\s*$/', $value) === 1) {
            return (int) trim($value);
        }

        return $value;
    }

    private function normalizeInlineText(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return preg_replace('/\s+/', ' ', trim($value));
    }
}
