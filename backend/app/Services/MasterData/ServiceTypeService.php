<?php

namespace App\Services\MasterData;

use App\Actions\MasterData\ServiceTypeAction;
use App\Models\ServiceType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class ServiceTypeService
{
    public function __construct(
        private readonly ServiceTypeAction $actions,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, ServiceType>|Collection<int, ServiceType>
     */
    public function list(array $filters = []): LengthAwarePaginator|Collection
    {
        $query = ServiceType::query();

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
            'type', 'tipe' => 'tipe',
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
    public function create(array $data): ServiceType
    {
        return $this->actions->store($data);
    }

    public function findById(int|string $id): ServiceType
    {
        return ServiceType::findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ServiceType|int|string $serviceType, array $data): ServiceType
    {
        $model = $serviceType instanceof ServiceType ? $serviceType : ServiceType::findOrFail($serviceType);

        return $this->actions->update($model, $data);
    }

    public function delete(ServiceType|int|string $serviceType): void
    {
        $model = $serviceType instanceof ServiceType ? $serviceType : ServiceType::findOrFail($serviceType);

        $this->actions->delete($model);
    }
}
