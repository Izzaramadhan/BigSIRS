<?php

namespace App\Http\Requests\MasterData;

use App\Http\Requests\ListRequest;

class ListWardsRequest extends ListRequest
{
    /**
     * @var array<string, string>
     */
    private const array ALLOWED_SORTS = [
        'id' => 'id',
        'floor_id' => 'id_lantai',
        'id_lantai' => 'id_lantai',
        'code' => 'kode',
        'kode' => 'kode',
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
            'floor_id' => ['nullable', 'integer', 'min:1'],
            'building_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', 'max:50'],
            'sortBy' => ['nullable', 'string', 'max:50'],
            'direction' => ['nullable', 'string', 'in:asc,desc,ASC,DESC'],
            'per_page' => ['nullable'],
        ];
    }

    public function floorId(): ?int
    {
        $raw = $this->query('floor_id');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    public function buildingId(): ?int
    {
        $raw = $this->query('building_id');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    /**
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    public function wardSort(): array
    {
        return $this->resolvedSort(self::ALLOWED_SORTS, 'nama', 'asc');
    }
}
