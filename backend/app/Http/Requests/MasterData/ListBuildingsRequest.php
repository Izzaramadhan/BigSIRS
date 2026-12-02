<?php

namespace App\Http\Requests\MasterData;

use App\Http\Requests\ListRequest;

class ListBuildingsRequest extends ListRequest
{
    /**
     * @var array<string, string>
     */
    private const array ALLOWED_SORTS = [
        'id' => 'id',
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
            'sort' => ['nullable', 'string', 'max:50'],
            'sortBy' => ['nullable', 'string', 'max:50'],
            'direction' => ['nullable', 'string', 'in:asc,desc,ASC,DESC'],
            'per_page' => ['nullable'],
        ];
    }

    /**
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    public function buildingSort(): array
    {
        return $this->resolvedSort(self::ALLOWED_SORTS, 'nama', 'asc');
    }
}
