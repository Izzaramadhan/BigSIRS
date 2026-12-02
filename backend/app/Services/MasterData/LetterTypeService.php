<?php

namespace App\Services\MasterData;

use App\Actions\MasterData\LetterTypeAction;
use App\Models\LetterType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class LetterTypeService
{
    public function __construct(
        private readonly LetterTypeAction $actions,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, LetterType>|Collection<int, LetterType>
     */
    public function list(array $filters = []): LengthAwarePaginator|Collection
    {
        $query = LetterType::query();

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
    public function create(array $data): LetterType
    {
        return $this->actions->store($data);
    }

    public function findById(int|string $id): LetterType
    {
        return LetterType::findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(LetterType|int|string $letterType, array $data): LetterType
    {
        $model = $letterType instanceof LetterType ? $letterType : LetterType::findOrFail($letterType);

        return $this->actions->update($model, $data);
    }

    public function updateStatus(LetterType|int|string $letterType, bool $isActive): LetterType
    {
        $model = $letterType instanceof LetterType ? $letterType : LetterType::findOrFail($letterType);

        return $this->actions->updateStatus($model, $isActive);
    }

    public function delete(LetterType|int|string $letterType): void
    {
        $model = $letterType instanceof LetterType ? $letterType : LetterType::findOrFail($letterType);

        $this->actions->delete($model);
    }
}
