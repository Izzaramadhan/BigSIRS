<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\Ward\DeleteWardAction;
use App\Actions\MasterData\Ward\StoreWardAction;
use App\Actions\MasterData\Ward\UpdateWardAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesFacilityOptions;
use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ListWardsRequest;
use App\Http\Requests\MasterData\StoreWardRequest;
use App\Http\Requests\MasterData\UpdateWardRequest;
use App\Http\Resources\MasterData\WardResource;
use App\Models\MasterData\Ward;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WardController extends Controller
{
    use HandlesFacilityOptions;
    use RunsAsEditor;

    /**
     * Return bounded active ward options for selectors.
     */
    public function options(ListWardsRequest $request): AnonymousResourceCollection
    {
        $query = Ward::with('floor.building');

        if (($floorId = $request->floorId()) !== null) {
            $query->where('id_lantai', $floorId);
        }

        if (($buildingId = $request->buildingId()) !== null) {
            $query->whereHas('floor', fn (Builder $fq) => $fq->where('id_gedung', $buildingId));
        }

        return $this->respondFacilityOptions(
            request: $request,
            modelClass: Ward::class,
            query: $query,
            resourceClass: WardResource::class,
        );
    }

    /**
     * Display a listing of wards from SIMRS `ref_bangsal`.
     */
    public function index(ListWardsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Ward::class);

        $sort = $request->wardSort();
        $query = Ward::with('floor.building');

        if (($floorId = $request->floorId()) !== null) {
            $query->where('id_lantai', $floorId);
        }

        if (($buildingId = $request->buildingId()) !== null) {
            $query->whereHas('floor', fn (Builder $fq) => $fq->where('id_gedung', $buildingId));
        }

        if (($search = $request->searchTerm()) !== null) {
            $query->search($search);
        }

        $query->orderBy($sort['column'], $sort['direction']);

        if ($request->wantsAllRecords()) {
            return WardResource::collection($query->get());
        }

        return WardResource::collection(
            $query->paginate($request->perPage())
        );
    }

    /**
     * Store a newly created ward in SIMRS `ref_bangsal`.
     */
    public function store(StoreWardRequest $request, StoreWardAction $action): JsonResponse
    {
        Gate::authorize('create', Ward::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $ward = $this->runAsEditor(
            $legacyUserId,
            static fn (): Ward => $action->handle($request->toColumns()),
        );

        return (new WardResource($ward))->response()->setStatusCode(201);
    }

    /**
     * Display the specified ward.
     */
    public function show(int|string $ward): WardResource
    {
        Gate::authorize('view', Ward::class);

        $model = Ward::with('floor.building')->findOrFail($ward);

        return new WardResource($model);
    }

    /**
     * Update the specified ward in SIMRS `ref_bangsal`.
     */
    public function update(UpdateWardRequest $request, int|string $ward, UpdateWardAction $action): WardResource
    {
        Gate::authorize('update', Ward::class);

        $model = Ward::findOrFail($ward);
        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Ward => $action->handle($model, $request->toColumns()),
        );

        return new WardResource($updated);
    }

    /**
     * Soft delete the specified ward inside a locked dependency-checked transaction.
     */
    public function destroy(Request $request, int|string $ward, DeleteWardAction $action): Response
    {
        Gate::authorize('delete', Ward::class);

        $model = Ward::findOrFail($ward);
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
