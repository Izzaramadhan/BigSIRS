<?php

namespace App\Http\Requests\MasterData;

use App\Http\Requests\ListRequest;

class ListBedsRequest extends ListRequest
{
    /**
     * @var array<string, string>
     */
    private const array ALLOWED_SORTS = [
        'id' => 'id',
        'room_id' => 'id_kamar',
        'id_kamar' => 'id_kamar',
        'name' => 'nama',
        'nama' => 'nama',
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
            'room_id' => ['nullable', 'integer', 'min:1'],
            'ward_id' => ['nullable', 'integer', 'min:1'],
            'room_class_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', 'max:50'],
            'sortBy' => ['nullable', 'string', 'max:50'],
            'direction' => ['nullable', 'string', 'in:asc,desc,ASC,DESC'],
            'per_page' => ['nullable'],
        ];
    }

    public function roomId(): ?int
    {
        $raw = $this->query('room_id');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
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
    public function bedSort(): array
    {
        return $this->resolvedSort(self::ALLOWED_SORTS, 'nama', 'asc');
    }
}
