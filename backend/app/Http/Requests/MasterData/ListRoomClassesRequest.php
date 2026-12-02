<?php

namespace App\Http\Requests\MasterData;

use App\Http\Requests\ListRequest;

class ListRoomClassesRequest extends ListRequest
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
        'price' => 'harga',
        'harga' => 'harga',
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
    public function roomClassSort(): array
    {
        return $this->resolvedSort(self::ALLOWED_SORTS, 'nama', 'asc');
    }
}
