<?php

namespace App\Http\Requests\MasterData;

use App\Models\User;
use App\Support\SimrsFacilityConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class RoomClassFormRequest extends FacilityFormRequest
{
    public const int NAME_MAX_LENGTH = 50;

    public const int CODE_MAX_LENGTH = 10;

    public const int DESCRIPTION_MAX_LENGTH = 50;

    public const int APLICARE_CODE_MAX_LENGTH = 5;

    public const int SIRS_CODE_MAX_LENGTH = 100;

    protected function requiredMenuPermission(): string
    {
        return User::MENU_MASTER_DATA_ROOM_CLASSES;
    }

    protected function prepareForValidation(): void
    {
        $price = $this->input('price');

        $this->merge([
            'code' => $this->normalizeInlineText($this->input('code')),
            'name' => $this->normalizeInlineText($this->input('name')),
            'price' => $price === '' ? null : $price,
            'description' => $this->normalizeNullableText($this->input('description')),
            'aplicare_code' => $this->normalizeNullableInlineText($this->input('aplicare_code')),
            'sirs_code' => $this->normalizeNullableInlineText($this->input('sirs_code')),
        ]);
    }

    protected function targetRoomClassId(): mixed
    {
        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $roomClassId = $this->targetRoomClassId();
        $connection = SimrsFacilityConnection::name();

        return [
            'code' => [
                'bail',
                'required',
                'string',
                'max:'.self::CODE_MAX_LENGTH,
                SimrsRule::unique(
                    table: 'ref_kelas',
                    column: 'kode',
                    message: 'Kode kelas sudah digunakan.',
                    ignoreId: $roomClassId,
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
                    table: 'ref_kelas',
                    column: 'nama',
                    message: 'Nama kelas sudah digunakan.',
                    ignoreId: $roomClassId,
                    caseInsensitive: true,
                    connection: $connection,
                ),
            ],
            'price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX_LENGTH],
            'aplicare_code' => ['nullable', 'string', 'max:'.self::APLICARE_CODE_MAX_LENGTH],
            'sirs_code' => ['nullable', 'string', 'max:'.self::SIRS_CODE_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Kode kelas wajib diisi.',
            'code.string' => 'Kode kelas harus berupa teks.',
            'code.max' => 'Kode kelas maksimal '.self::CODE_MAX_LENGTH.' karakter.',
            'name.required' => 'Nama kelas wajib diisi.',
            'name.string' => 'Nama kelas harus berupa teks.',
            'name.max' => 'Nama kelas maksimal '.self::NAME_MAX_LENGTH.' karakter.',
            'price.required' => 'Harga kelas wajib diisi.',
            'price.numeric' => 'Harga kelas harus berupa angka.',
            'price.min' => 'Harga kelas tidak boleh bernilai negatif.',
            'description.string' => 'Deskripsi kelas harus berupa teks.',
            'description.max' => 'Deskripsi kelas maksimal '.self::DESCRIPTION_MAX_LENGTH.' karakter.',
            'aplicare_code.string' => 'Kode Aplicare harus berupa teks.',
            'aplicare_code.max' => 'Kode Aplicare maksimal '.self::APLICARE_CODE_MAX_LENGTH.' karakter.',
            'sirs_code.string' => 'Kode SIRS harus berupa teks.',
            'sirs_code.max' => 'Kode SIRS maksimal '.self::SIRS_CODE_MAX_LENGTH.' karakter.',
        ];
    }

    /**
     * @return array{kode: string, nama: string, harga: int, deskripsi: ?string, kode_aplicares: ?string, kode_sirs: ?string}
     */
    public function toColumns(): array
    {
        $validated = $this->validated();

        return [
            'kode' => (string) $validated['code'],
            'nama' => (string) $validated['name'],
            'harga' => (int) round((float) $validated['price']),
            'deskripsi' => isset($validated['description']) && is_string($validated['description'])
                ? $validated['description']
                : null,
            'kode_aplicares' => isset($validated['aplicare_code']) && is_string($validated['aplicare_code'])
                ? $validated['aplicare_code']
                : null,
            'kode_sirs' => isset($validated['sirs_code']) && is_string($validated['sirs_code'])
                ? $validated['sirs_code']
                : null,
        ];
    }
}
