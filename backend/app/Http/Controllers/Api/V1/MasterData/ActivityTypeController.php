<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MasterData\StoreActivityTypeRequest;
use App\Http\Requests\Api\V1\MasterData\UpdateActivityTypeRequest;
use App\Http\Resources\Api\V1\MasterData\ActivityTypeResource;
use App\Models\ActivityType;
use App\Services\MasterData\ActivityTypeService;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ActivityTypeController extends Controller
{
    use RunsAsEditor;

    public function __construct(
        private readonly ActivityTypeService $activityTypeService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ActivityType::class);

        $activityTypes = $this->activityTypeService->list([
            'search' => $request->input('search'),
            'parent_id' => $request->input('parent_id'),
            'is_active' => $request->input('is_active'),
            'sort_by' => $request->input('sort_by', 'nama'),
            'sort_dir' => $request->input('sort_dir', 'asc'),
            'per_page' => $request->input('per_page', 15),
            'all' => $request->boolean('all'),
        ]);

        return ActivityTypeResource::collection($activityTypes);
    }

    public function store(StoreActivityTypeRequest $request): JsonResponse
    {
        Gate::authorize('create', ActivityType::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $activityType = $this->runAsEditor(
            $legacyUserId,
            fn (): ActivityType => $this->activityTypeService->create($request->validated()),
        );

        return (new ActivityTypeResource($activityType))->response()->setStatusCode(201);
    }

    public function show(int|string $activityType): ActivityTypeResource
    {
        $model = $this->activityTypeService->findById($activityType);
        Gate::authorize('view', $model);

        return new ActivityTypeResource($model);
    }

    public function update(UpdateActivityTypeRequest $request, int|string $activityType): ActivityTypeResource
    {
        $model = $this->activityTypeService->findById($activityType);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            fn (): ActivityType => $this->activityTypeService->update($model, $request->validated()),
        );

        return new ActivityTypeResource($updated);
    }

    public function destroy(Request $request, int|string $activityType): JsonResponse
    {
        $model = $this->activityTypeService->findById($activityType);
        Gate::authorize('delete', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $this->runAsEditor(
            $legacyUserId,
            function () use ($model): void {
                $this->activityTypeService->delete($model);
            },
        );

        return response()->json([
            'message' => 'Jenis kegiatan berhasil dihapus',
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        Gate::authorize('viewOptions', ActivityType::class);
        $excludeId = $request->input('exclude_id');

        $all = ActivityType::query()->orderBy('nama')->get();

        $descendants = [];
        if ($excludeId !== null && $excludeId !== '') {
            $descendants[] = (int) $excludeId;
            $this->collectDescendantIds($all, (int) $excludeId, $descendants);
        }

        $tree = [];
        $this->buildFlatTree($all, null, 0, $tree, $descendants);

        return response()->json([
            'data' => $tree,
        ]);
    }

    /**
     * @param  Collection<int, ActivityType>  $collection
     * @param  list<int>  $result
     */
    private function collectDescendantIds(Collection $collection, int $parentId, array &$result): void
    {
        foreach ($collection as $item) {
            if ((int) ($item->parent_id ?? 0) === $parentId) {
                $result[] = (int) $item->id;
                $this->collectDescendantIds($collection, (int) $item->id, $result);
            }
        }
    }

    /**
     * @param  Collection<int, ActivityType>  $collection
     * @param  list<array{id: int, name: string, original_name: string}>  $result
     * @param  list<int>  $excludeIds
     */
    private function buildFlatTree(Collection $collection, ?int $parentId, int $level, array &$result, array $excludeIds): void
    {
        foreach ($collection as $item) {
            if ($item->parent_id === $parentId && ! in_array((int) $item->id, $excludeIds, true)) {
                $prefix = str_repeat('-', $level * 2);
                $prefix = $prefix !== '' ? $prefix.' ' : '';

                $result[] = [
                    'id' => (int) $item->id,
                    'name' => $prefix.$item->name,
                    'original_name' => $item->name,
                ];

                $this->buildFlatTree($collection, (int) $item->id, $level + 1, $result, $excludeIds);
            }
        }
    }
}
