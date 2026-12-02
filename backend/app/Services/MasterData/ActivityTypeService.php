<?php

namespace App\Services\MasterData;

use App\Actions\MasterData\ActivityTypeAction;
use App\Models\ActivityType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class ActivityTypeService
{
    public function __construct(
        private readonly ActivityTypeAction $actions,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, ActivityType>|Collection<int, ActivityType>
     */
    public function list(array $filters = []): LengthAwarePaginator|Collection
    {
        $query = ActivityType::query()->with(['parent']);

        if (! empty($filters['search'])) {
            $query->search((string) $filters['search']);
        }

        if (isset($filters['parent_id']) && $filters['parent_id'] !== '') {
            if ($filters['parent_id'] === 'root') {
                $query->whereNull('parent_id');
            } else {
                $query->where('parent_id', $filters['parent_id']);
            }
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $active = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN);
            $query->where('status', $active ? 1 : 0);
        }

        $sortBy = $filters['sort_by'] ?? 'nama';
        $column = match ($sortBy) {
            'id' => 'id',
            'status', 'is_active' => 'status',
            'parent_id' => 'parent_id',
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
    public function create(array $data): ActivityType
    {
        return $this->actions->store($data);
    }

    public function findById(int|string $id): ActivityType
    {
        return ActivityType::with(['parent', 'children'])->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ActivityType|int|string $activityType, array $data): ActivityType
    {
        $model = $activityType instanceof ActivityType ? $activityType : ActivityType::findOrFail($activityType);

        return $this->actions->update($model, $data);
    }

    public function delete(ActivityType|int|string $activityType): void
    {
        $model = $activityType instanceof ActivityType ? $activityType : ActivityType::findOrFail($activityType);

        $this->actions->delete($model);
    }
}
