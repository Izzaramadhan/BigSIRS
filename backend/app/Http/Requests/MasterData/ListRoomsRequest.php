<?php

namespace App\Http\Requests\MasterData;

use App\Http\Requests\ListRequest;

class ListRoomsRequest extends ListRequest
{
    /**
     * @var array<string, string>
     */
    private const array ALLOWED_SORTS = [
        'id' => 'id',
        'code' => 'kode',
        'kode' => 'kode',
        'name' => 'nama',
        'nama' => 'nama',
        'ward_id' => 'id_bangsal',
        'id_bangsal' => 'id_bangsal',
        'room_class_id' => 'id_kelas',
        'class_id' => 'id_kelas',
        'id_kelas' => 'id_kelas',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'ward_id' => ['nullable', 'integer', 'min:1'],
            'room_class_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', 'max:50'],
            'sortBy' => ['nullable', 'string', 'max:50'],
            'direction' => ['nullable', 'string', 'in:asc,desc,ASC,DESC'],
            'per_page' => ['nullable'],
        ];
    }

    public function wardId(): ?int
    {
        $raw = $this->query('ward_id');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    public function roomClassId(): ?int
    {
        $raw = $this->query('room_class_id');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    /**
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    public function roomSort(): array
    {
        return $this->resolvedSort(self::ALLOWED_SORTS, 'created_at', 'desc');
    }
}
