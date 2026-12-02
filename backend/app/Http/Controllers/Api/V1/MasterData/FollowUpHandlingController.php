<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\FollowUpHandlingAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesSimrsReferenceIndex;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreFollowUpHandlingRequest;
use App\Http\Requests\MasterData\UpdateFollowUpHandlingRequest;
use App\Http\Resources\MasterData\FollowUpHandlingResource;
use App\Models\MasterData\FollowUpHandling;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class FollowUpHandlingController extends Controller
{
    use HandlesSimrsReferenceIndex;

    /**
     * @var array<string, string>
     */
    private const array SORT_COLUMNS = [
        'id' => 'id',
        'code' => 'kode',
        'kode' => 'kode',
        'name' => 'nama',
        'nama' => 'nama',
        'is_active' => 'status',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', FollowUpHandling::class);

        $query = $this->applySimrsListQuery(
            FollowUpHandling::query(),
            $request,
            self::SORT_COLUMNS,
            'nama',
            1,
            0,
        );

        return $this->respondSimrsCollection($query, $request, FollowUpHandlingResource::class);
    }

    public function store(StoreFollowUpHandlingRequest $request, FollowUpHandlingAction $action): JsonResponse
    {
        Gate::authorize('create', FollowUpHandling::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $handling = $this->runAsEditor(
            $legacyUserId,
            static fn (): FollowUpHandling => $action->store($request->validated()),
        );

        return (new FollowUpHandlingResource($handling))->response()->setStatusCode(201);
    }

    public function show(int|string $followUpHandling): FollowUpHandlingResource
    {
        $model = FollowUpHandling::findOrFail($followUpHandling);
        Gate::authorize('view', $model);

        return new FollowUpHandlingResource($model);
    }

    public function update(UpdateFollowUpHandlingRequest $request, int|string $followUpHandling, FollowUpHandlingAction $action): FollowUpHandlingResource
    {
        $model = FollowUpHandling::findOrFail($followUpHandling);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): FollowUpHandling => $action->update($model, $request->validated()),
        );

        return new FollowUpHandlingResource($updated);
    }

    public function destroy(Request $request, int|string $followUpHandling, FollowUpHandlingAction $action): Response
    {
        $model = FollowUpHandling::findOrFail($followUpHandling);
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
