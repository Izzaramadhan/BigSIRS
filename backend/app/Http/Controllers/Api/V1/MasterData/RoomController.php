<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\Room\DeleteRoomAction;
use App\Actions\MasterData\Room\StoreRoomAction;
use App\Actions\MasterData\Room\UpdateRoomAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\AuthorizesMasterDataLookup;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesFacilityOptions;
use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ListRoomsRequest;
use App\Http\Requests\MasterData\StoreRoomRequest;
use App\Http\Requests\MasterData\UpdateRoomRequest;
use App\Http\Resources\MasterData\RoomResource;
use App\Models\MasterData\Room;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class RoomController extends Controller
{
    use AuthorizesMasterDataLookup;
    use HandlesFacilityOptions;
    use RunsAsEditor;

    /**
     * Return bounded active room options for selectors.
     */
    public function options(ListRoomsRequest $request): AnonymousResourceCollection
    {
        $query = Room::with(['ward.floor.building', 'roomClass']);

        if (($wardId = $request->wardId()) !== null) {
            $query->where('id_bangsal', $wardId);
        }

        if (($roomClassId = $request->roomClassId()) !== null) {
            $query->where('id_kelas', $roomClassId);
        }

        return $this->respondFacilityOptions(
            request: $request,
            modelClass: Room::class,
            query: $query,
            resourceClass: RoomResource::class,
        );
    }

    /**
     * Display a listing of rooms from SIMRS `ref_kamar`.
     */
    public function index(ListRoomsRequest $request): AnonymousResourceCollection
    {
        $this->authorizeMasterDataIndex($request, Room::class);

        $sort = $request->roomSort();
        $query = Room::with(['ward.floor.building', 'roomClass']);

        if (($wardId = $request->wardId()) !== null) {
            $query->where('id_bangsal', $wardId);
        }

        if (($roomClassId = $request->roomClassId()) !== null) {
            $query->where('id_kelas', $roomClassId);
        }

        if (($search = $request->searchTerm()) !== null) {
            $query->search($search);
        }

        $query->orderBy($sort['column'], $sort['direction']);

        if ($request->wantsAllRecords()) {
            return RoomResource::collection($query->get());
        }

        return RoomResource::collection(
            $query->paginate($request->perPage())
        );
    }

    /**
     * Store a newly created room in SIMRS `ref_kamar`.
     */
    public function store(StoreRoomRequest $request, StoreRoomAction $action): JsonResponse
    {
        Gate::authorize('create', Room::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $room = $this->runAsEditor(
            $legacyUserId,
            static fn (): Room => $action->handle($request->toColumns()),
        );

        return (new RoomResource($room))->response()->setStatusCode(201);
    }

    /**
     * Display the specified room.
     */
    public function show(int|string $room): RoomResource
    {
        Gate::authorize('view', Room::class);

        $model = Room::with(['ward.floor.building', 'roomClass'])->findOrFail($room);

        return new RoomResource($model);
    }

    /**
     * Update the specified room in SIMRS `ref_kamar`.
     */
    public function update(UpdateRoomRequest $request, int|string $room, UpdateRoomAction $action): RoomResource
    {
        Gate::authorize('update', Room::class);

        $model = Room::findOrFail($room);
        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Room => $action->handle($model, $request->toColumns()),
        );

        return new RoomResource($updated);
    }

    /**
     * Soft delete the specified room inside a locked dependency-checked transaction.
     */
    public function destroy(Request $request, int|string $room, DeleteRoomAction $action): Response
    {
        Gate::authorize('delete', Room::class);

        $model = Room::findOrFail($room);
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
