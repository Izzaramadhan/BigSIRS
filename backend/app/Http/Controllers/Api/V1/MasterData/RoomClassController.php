<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\RoomClass\DeleteRoomClassAction;
use App\Actions\MasterData\RoomClass\StoreRoomClassAction;
use App\Actions\MasterData\RoomClass\UpdateRoomClassAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesFacilityOptions;
use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ListRoomClassesRequest;
use App\Http\Requests\MasterData\StoreRoomClassRequest;
use App\Http\Requests\MasterData\UpdateRoomClassRequest;
use App\Http\Resources\MasterData\RoomClassResource;
use App\Models\MasterData\RoomClass;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class RoomClassController extends Controller
{
    use HandlesFacilityOptions;
    use RunsAsEditor;

    /**
     * Return bounded active room class options for selectors.
     */
    public function options(ListRoomClassesRequest $request): AnonymousResourceCollection
    {
        return $this->respondFacilityOptions(
            request: $request,
            modelClass: RoomClass::class,
            query: RoomClass::query(),
            resourceClass: RoomClassResource::class,
        );
    }

    /**
     * Display a listing of room classes from SIMRS `ref_kelas`.
     */
    public function index(ListRoomClassesRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', RoomClass::class);

        $sort = $request->roomClassSort();
        $query = RoomClass::query();

        if (($search = $request->searchTerm()) !== null) {
            $query->search($search);
        }

        $query->orderBy($sort['column'], $sort['direction']);

        if ($request->wantsAllRecords()) {
            return RoomClassResource::collection($query->get());
        }

        return RoomClassResource::collection(
            $query->paginate($request->perPage())
        );
    }

    /**
     * Store a newly created room class in SIMRS `ref_kelas`.
     */
    public function store(StoreRoomClassRequest $request, StoreRoomClassAction $action): JsonResponse
    {
        Gate::authorize('create', RoomClass::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $roomClass = $this->runAsEditor(
            $legacyUserId,
            static fn (): RoomClass => $action->handle($request->toColumns()),
        );

        return (new RoomClassResource($roomClass))->response()->setStatusCode(201);
    }

    /**
     * Display the specified room class.
     */
    public function show(int|string $roomClass): RoomClassResource
    {
        Gate::authorize('view', RoomClass::class);

        $model = RoomClass::findOrFail($roomClass);

        return new RoomClassResource($model);
    }

    /**
     * Update the specified room class in SIMRS `ref_kelas`.
     */
    public function update(UpdateRoomClassRequest $request, int|string $roomClass, UpdateRoomClassAction $action): RoomClassResource
    {
        Gate::authorize('update', RoomClass::class);

        $model = RoomClass::findOrFail($roomClass);
        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): RoomClass => $action->handle($model, $request->toColumns()),
        );

        return new RoomClassResource($updated);
    }

    /**
     * Soft delete the specified room class inside a locked dependency-checked transaction.
     */
    public function destroy(Request $request, int|string $roomClass, DeleteRoomClassAction $action): Response
    {
        Gate::authorize('delete', RoomClass::class);

        $model = RoomClass::findOrFail($roomClass);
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
