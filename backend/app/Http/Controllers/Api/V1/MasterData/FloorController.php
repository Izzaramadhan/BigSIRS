<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\Floor\DeleteFloorAction;
use App\Actions\MasterData\Floor\StoreFloorAction;
use App\Actions\MasterData\Floor\UpdateFloorAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesFacilityOptions;
use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ListFloorsRequest;
use App\Http\Requests\MasterData\StoreFloorRequest;
use App\Http\Requests\MasterData\UpdateFloorRequest;
use App\Http\Resources\MasterData\FloorResource;
use App\Models\MasterData\Floor;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class FloorController extends Controller
{
    use HandlesFacilityOptions;
    use RunsAsEditor;

    /**
     * Return bounded active floor options for selectors.
     */
    public function options(ListFloorsRequest $request): AnonymousResourceCollection
    {
        $query = Floor::with('building');

        if (($buildingId = $request->buildingId()) !== null) {
            $query->where('id_gedung', $buildingId);
        }

        return $this->respondFacilityOptions(
            request: $request,
            modelClass: Floor::class,
            query: $query,
            resourceClass: FloorResource::class,
        );
    }

    /**
     * Display a listing of floors from SIMRS `ref_lantai`.
     */
    public function index(ListFloorsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Floor::class);

        $sort = $request->floorSort();
        $query = Floor::with('building');

        if (($buildingId = $request->buildingId()) !== null) {
            $query->where('id_gedung', $buildingId);
        }

        if (($search = $request->searchTerm()) !== null) {
            $query->search($search);
        }

        $query->orderBy($sort['column'], $sort['direction']);

        if ($request->wantsAllRecords()) {
            return FloorResource::collection($query->get());
        }

        return FloorResource::collection(
            $query->paginate($request->perPage())
        );
    }

    /**
     * Store a newly created floor in SIMRS `ref_lantai`.
     */
    public function store(StoreFloorRequest $request, StoreFloorAction $action): JsonResponse
    {
        Gate::authorize('create', Floor::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $floor = $this->runAsEditor(
            $legacyUserId,
            static fn (): Floor => $action->handle($request->toColumns()),
        );

        return (new FloorResource($floor))->response()->setStatusCode(201);
    }

    /**
     * Display the specified floor.
     */
    public function show(int|string $floor): FloorResource
    {
        Gate::authorize('view', Floor::class);

        $model = Floor::with('building')->findOrFail($floor);

        return new FloorResource($model);
    }

    /**
     * Update the specified floor in SIMRS `ref_lantai`.
     */
    public function update(UpdateFloorRequest $request, int|string $floor, UpdateFloorAction $action): FloorResource
    {
        Gate::authorize('update', Floor::class);

        $model = Floor::findOrFail($floor);
        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Floor => $action->handle($model, $request->toColumns()),
        );

        return new FloorResource($updated);
    }

    /**
     * Soft delete the specified floor inside a locked dependency-checked transaction.
     */
    public function destroy(Request $request, int|string $floor, DeleteFloorAction $action): Response
    {
        Gate::authorize('delete', Floor::class);

        $model = Floor::findOrFail($floor);
        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $this->runAsEditor(
            $legacyUserId,
            static function () use ($action, $model): void {
                $action->handle($model);
            },
        );

        return response()->noContent();
    }
}
