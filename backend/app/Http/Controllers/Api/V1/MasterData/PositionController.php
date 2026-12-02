<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\PositionAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesSimrsReferenceIndex;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StorePositionRequest;
use App\Http\Requests\MasterData\UpdatePositionRequest;
use App\Http\Resources\MasterData\PositionResource;
use App\Models\MasterData\Position;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class PositionController extends Controller
{
    use HandlesSimrsReferenceIndex;

    /**
     * @var array<string, string>
     */
    private const array SORT_COLUMNS = [
        'id' => 'id',
        'code' => 'kode',
        'kode' => 'kode',
        'name' => 'jabatan',
        'jabatan' => 'jabatan',
        'is_active' => 'status',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Position::class);

        $query = $this->applySimrsListQuery(
            Position::query(),
            $request,
            self::SORT_COLUMNS,
            'jabatan',
        );

        return $this->respondSimrsCollection($query, $request, PositionResource::class);
    }

    public function store(StorePositionRequest $request, PositionAction $action): JsonResponse
    {
        Gate::authorize('create', Position::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $position = $this->runAsEditor(
            $legacyUserId,
            static fn (): Position => $action->store($request->validated()),
        );

        return (new PositionResource($position))->response()->setStatusCode(201);
    }

    public function show(int|string $position): PositionResource
    {
        $model = Position::findOrFail($position);
        Gate::authorize('view', $model);

        return new PositionResource($model);
    }

    public function update(UpdatePositionRequest $request, int|string $position, PositionAction $action): PositionResource
    {
        $model = Position::findOrFail($position);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Position => $action->update($model, $request->validated()),
        );

        return new PositionResource($updated);
    }

    public function destroy(Request $request, int|string $position, PositionAction $action): JsonResponse
    {
        $model = Position::findOrFail($position);
        Gate::authorize('delete', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $this->runAsEditor(
            $legacyUserId,
            static function () use ($action, $model): void {
                $action->delete($model);
            },
        );

        return response()->json([
            'message' => 'Data jabatan berhasil dihapus',
        ]);
    }
}
