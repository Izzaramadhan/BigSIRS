<?php

namespace App\Http\Controllers\Api\V1\MasterData\Concerns;

use App\Enums\ActiveFlag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * Standarkan endpoint `/options` untuk cluster fasilitas SIMRS agar aktif,
 * terurut ascending, dibatasi jumlahnya, dan memeriksa izin `viewOptions`.
 */
trait HandlesFacilityOptions
{
    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  Builder<TModel>  $query
     * @param  class-string<JsonResource>  $resourceClass
     */
    protected function respondFacilityOptions(
        Request $request,
        string $modelClass,
        Builder $query,
        string $resourceClass,
        string $orderColumn = 'nama',
        int $defaultLimit = 200,
    ): AnonymousResourceCollection {
        Gate::authorize('viewOptions', $modelClass);

        $query->where($query->getModel()->getTable().'.status', ActiveFlag::Active->value);

        $rawSearch = $request->query('search');
        if (is_string($rawSearch) && trim($rawSearch) !== '' && method_exists($query->getModel(), 'scopeSearch')) {
            /** @phpstan-ignore method.notFound */
            $query->search(trim($rawSearch));
        }

        $rawLimit = $request->query('limit');
        $limit = is_numeric($rawLimit)
            ? min(max((int) $rawLimit, 1), 500)
            : $defaultLimit;

        return $resourceClass::collection(
            $query->orderBy($orderColumn, 'asc')->limit($limit)->get()
        );
    }
}
