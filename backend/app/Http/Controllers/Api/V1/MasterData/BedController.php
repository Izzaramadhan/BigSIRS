<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\Bed\DeleteBedAction;
use App\Actions\MasterData\Bed\StoreBedAction;
use App\Actions\MasterData\Bed\UpdateBedAction;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Api\V1\MasterData\Concerns\AuthorizesMasterDataLookup;
use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ListBedsRequest;
use App\Http\Requests\MasterData\StoreBedRequest;
use App\Http\Requests\MasterData\UpdateBedRequest;
use App\Http\Resources\MasterData\BedResource;
use App\Models\MasterData\Bed;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class BedController extends Controller
{
    use AuthorizesMasterDataLookup;
    use RunsAsEditor;

    /**
     * Display a listing of beds from SIMRS `ref_bed`.
     */
    public function index(ListBedsRequest $request): AnonymousResourceCollection
    {
        $this->authorizeMasterDataIndex($request, Bed::class);

        $sort = $request->bedSort();
        $query = app(Bed::class)->newQuery()->with(['room.ward.floor.building', 'room.roomClass']);

        if (($roomId = $request->roomId()) !== null) {
            $query->where('id_kamar', $roomId);
        }

        if (($wardId = $request->wardId()) !== null) {
            $query->whereHas('room', fn (Builder $rq) => $rq->where('id_bangsal', $wardId));
        }

        if (($roomClassId = $request->roomClassId()) !== null) {
            $query->whereHas('room', fn (Builder $rq) => $rq->where('id_kelas', $roomClassId));
        }

        if (($search = $request->searchTerm()) !== null) {
            $query->search($search);
        }

        $query->orderBy($sort['column'], $sort['direction']);

        if ($request->wantsAllRecords()) {
            return BedResource::collection($query->get());
        }

        return BedResource::collection(
            $query->paginate($request->perPage())
        );
    }

    /**
     * Store a newly created bed in SIMRS `ref_bed`.
     */
    public function store(StoreBedRequest $request, StoreBedAction $action): JsonResponse
    {
        Gate::authorize('create', Bed::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $bed = $this->runAsEditor(
            $legacyUserId,
            static fn (): Bed => $action->handle($request->toColumns()),
        );

        return (new BedResource($bed))->response()->setStatusCode(201);
    }

    /**
     * Display the specified bed.
     */
    public function show(int|string $bed): BedResource
    {
        Gate::authorize('view', Bed::class);

        $model = app(Bed::class)->newQuery()
            ->with(['room.ward.floor.building', 'room.roomClass'])
            ->findOrFail($bed);

        return new BedResource($model);
    }

    /**
     * Update the specified bed in SIMRS `ref_bed`.
     */
    public function update(UpdateBedRequest $request, int|string $bed, UpdateBedAction $action): BedResource
    {
        Gate::authorize('update', Bed::class);

        $model = app(Bed::class)->newQuery()->findOrFail($bed);
        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Bed => $action->handle($model, $request->toColumns()),
        );

        return new BedResource($updated);
    }

    /**
     * Soft delete the specified bed inside a locked dependency-checked transaction.
     */
    public function destroy(int|string|Bed $bed): Response|JsonResponse
    {
        Gate::authorize('delete', Bed::class);

        $model = $bed instanceof Bed
            ? $bed
            : app(Bed::class)->newQuery()->findOrFail($bed);
        $legacyUserId = ResolvesLegacyAuditUser::resolve(request());

        try {
            $this->runAsEditor(
                $legacyUserId,
                static function () use ($model): void {
                    app(DeleteBedAction::class)->handle($model);
                },
            );
        } catch (BusinessRuleException $exception) {
            return $exception->render();
        }

        return response()->noContent();
    }
}
