<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\OccupationAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesSimrsReferenceIndex;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreOccupationRequest;
use App\Http\Requests\MasterData\UpdateOccupationRequest;
use App\Http\Resources\MasterData\OccupationResource;
use App\Models\Occupation;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class OccupationController extends Controller
{
    use HandlesSimrsReferenceIndex;

    /**
     * @var array<string, string>
     */
    private const array SORT_COLUMNS = [
        'id' => 'id',
        'name' => 'pekerjaan',
        'pekerjaan' => 'pekerjaan',
        'is_active' => 'status',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Occupation::class);

        $query = $this->applySimrsListQuery(
            Occupation::query(),
            $request,
            self::SORT_COLUMNS,
            'id',
        );

        return $this->respondSimrsCollection($query, $request, OccupationResource::class);
    }

    public function store(StoreOccupationRequest $request, OccupationAction $action): JsonResponse
    {
        Gate::authorize('create', Occupation::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $occupation = $this->runAsEditor(
            $legacyUserId,
            static fn (): Occupation => $action->store($request->validated()),
        );

        return (new OccupationResource($occupation))->response()->setStatusCode(201);
    }

    public function show(int|string $occupation): OccupationResource
    {
        $model = Occupation::findOrFail($occupation);
        Gate::authorize('view', $model);

        return new OccupationResource($model);
    }

    public function update(UpdateOccupationRequest $request, int|string $occupation, OccupationAction $action): OccupationResource
    {
        $model = Occupation::findOrFail($occupation);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Occupation => $action->update($model, $request->validated()),
        );

        return new OccupationResource($updated);
    }

    public function destroy(Request $request, int|string $occupation, OccupationAction $action): Response
    {
        $model = Occupation::findOrFail($occupation);
        Gate::authorize('delete', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $this->runAsEditor(
            $legacyUserId,
            static function () use ($action, $model): void {
                $action->delete($model);
            },
        );

        return response()->noContent();
    }
}
