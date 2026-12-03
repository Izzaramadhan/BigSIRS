<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\Building\DeleteBuildingAction;
use App\Actions\MasterData\Building\StoreBuildingAction;
use App\Actions\MasterData\Building\UpdateBuildingAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesFacilityOptions;
use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ListBuildingsRequest;
use App\Http\Requests\MasterData\StoreBuildingRequest;
use App\Http\Requests\MasterData\UpdateBuildingRequest;
use App\Http\Resources\MasterData\BuildingResource;
use App\Models\MasterData\Building;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class BuildingController extends Controller
{
    use HandlesFacilityOptions;
    use RunsAsEditor;

    /**
     * Return bounded active building options for selectors.
     */
    public function options(ListBuildingsRequest $request): AnonymousResourceCollection
    {
        return $this->respondFacilityOptions(
            request: $request,
            modelClass: Building::class,
            query: Building::query(),
            resourceClass: BuildingResource::class,
        );
    }

    /**
     * Display a listing of buildings from SIMRS `ref_gedung`.
     */
    public function index(ListBuildingsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Building::class);

        $sort = $request->buildingSort();
        $query = Building::query();

        if (($search = $request->searchTerm()) !== null) {
            $query->search($search);
        }

        $query->orderBy($sort['column'], $sort['direction']);

        if ($request->wantsAllRecords()) {
            return BuildingResource::collection($query->get());
        }

        return BuildingResource::collection(
            $query->paginate($request->perPage())
        );
    }

    /**
     * Store a newly created building in SIMRS `ref_gedung`.
     */
    public function store(StoreBuildingRequest $request, StoreBuildingAction $action): JsonResponse
    {
        Gate::authorize('create', Building::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $building = $this->runAsEditor(
            $legacyUserId,
            static fn (): Building => $action->handle($request->toColumns()),
        );

        return (new BuildingResource($building))->response()->setStatusCode(201);
    }

    /**
     * Display the specified building.
     */
    public function show(int|string $building): BuildingResource
    {
        Gate::authorize('view', Building::class);

        $model = Building::findOrFail($building);

        return new BuildingResource($model);
    }

    /**
     * Update the specified building in SIMRS `ref_gedung`.
     */
    public function update(UpdateBuildingRequest $request, int|string $building, UpdateBuildingAction $action): BuildingResource
    {
        Gate::authorize('update', Building::class);

        $model = Building::findOrFail($building);
        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Building => $action->handle($model, $request->toColumns()),
        );

        return new BuildingResource($updated);
    }

    /**
     * Soft delete the specified building inside a locked dependency-checked transaction.
     */
    public function destroy(Request $request, int|string $building, DeleteBuildingAction $action): Response
    {
        Gate::authorize('delete', Building::class);

        $model = Building::findOrFail($building);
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
