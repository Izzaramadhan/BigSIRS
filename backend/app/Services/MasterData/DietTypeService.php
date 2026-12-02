<?php

namespace App\Services\MasterData;

use App\Actions\MasterData\DietTypeAction;
use App\Models\DietType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class DietTypeService
{
    public function __construct(
        private readonly DietTypeAction $actions,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, DietType>|Collection<int, DietType>
     */
    public function list(array $filters = []): LengthAwarePaginator|Collection
    {
        $query = DietType::query();

        if (! empty($filters['search'])) {
            $query->search((string) $filters['search']);
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $active = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN);
            $query->where('status', $active ? '1' : '0');
        }

        $sortBy = $filters['sort_by'] ?? 'nama';
        $column = match ($sortBy) {
            'id' => 'id',
            'status', 'is_active' => 'status',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            default => 'nama',
        };
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($column, $sortDir);

        if (! empty($filters['all'])) {
            return $query->get();
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): DietType
    {
        return $this->actions->store($data);
    }

    public function findById(int|string $id): DietType
    {
        return DietType::findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(DietType|int|string $dietType, array $data): DietType
    {
        $model = $dietType instanceof DietType ? $dietType : DietType::findOrFail($dietType);

        return $this->actions->update($model, $data);
    }

    public function delete(DietType|int|string $dietType): void
    {
        $model = $dietType instanceof DietType ? $dietType : DietType::findOrFail($dietType);

        $this->actions->delete($model);
    }
}
