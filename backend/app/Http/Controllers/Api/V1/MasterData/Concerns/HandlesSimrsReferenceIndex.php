<?php

namespace App\Http\Controllers\Api\V1\MasterData\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

trait HandlesSimrsReferenceIndex
{
    use RunsAsEditor;

    /**
     * Terapkan filter pencarian, status aktif, dan pengurutan kolom SIMRS yang aman terhadap allowlist.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, string>  $sortColumns
     * @return Builder<TModel>
     */
    private function applySimrsListQuery(
        Builder $query,
        Request $request,
        array $sortColumns,
        string $defaultSortColumn,
        int|string $activeStatus = '1',
        int|string $inactiveStatus = '0',
    ): Builder {
        $search = trim((string) ($request->input('search', $request->input('q', ''))));
        if ($search !== '') {
            $model = $query->getModel();
            if (method_exists($model, 'scopeSearch')) {
                $model->scopeSearch($query, $search);
            }
        }

        if ($request->has('is_active') && $request->input('is_active') !== '' && $request->input('is_active') !== 'all') {
            $active = filter_var($request->input('is_active'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
            if ($active !== null) {
                $query->where('status', $active ? $activeStatus : $inactiveStatus);
            }
        }

        $requestedSort = (string) ($request->input('sort', $request->input('sort_by', $request->input('sortBy', ''))));
        $column = $sortColumns[$requestedSort] ?? $defaultSortColumn;

        $rawDirection = strtolower((string) ($request->input('direction', $request->input('sort_dir', $request->input('sortDirection', 'asc')))));
        $direction = $rawDirection === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($column, $direction);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  class-string<JsonResource>  $resourceClass
     */
    private function respondSimrsCollection(
        Builder $query,
        Request $request,
        string $resourceClass,
        int $defaultPerPage = 15,
    ): AnonymousResourceCollection {
        if ($request->boolean('all')) {
            return $resourceClass::collection($query->get());
        }

        $perPage = min(max((int) $request->input('per_page', $defaultPerPage), 1), 100);

        return $resourceClass::collection($query->paginate($perPage));
    }
}
