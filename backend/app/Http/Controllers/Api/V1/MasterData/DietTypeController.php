<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MasterData\StoreDietTypeRequest;
use App\Http\Requests\Api\V1\MasterData\UpdateDietTypeRequest;
use App\Http\Resources\Api\V1\MasterData\DietTypeResource;
use App\Models\DietType;
use App\Services\MasterData\DietTypeService;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class DietTypeController extends Controller
{
    use RunsAsEditor;

    public function __construct(
        private readonly DietTypeService $dietTypeService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', DietType::class);

        $dietTypes = $this->dietTypeService->list([
            'search' => $request->input('search'),
            'is_active' => $request->input('is_active'),
            'sort_by' => $request->input('sort_by', 'nama'),
            'sort_dir' => $request->input('sort_dir', 'asc'),
            'per_page' => $request->input('per_page', 15),
            'all' => $request->boolean('all'),
        ]);

        return DietTypeResource::collection($dietTypes);
    }

    public function store(StoreDietTypeRequest $request): JsonResponse
    {
        Gate::authorize('create', DietType::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $dietType = $this->runAsEditor(
            $legacyUserId,
            fn (): DietType => $this->dietTypeService->create($request->validated()),
        );

        return (new DietTypeResource($dietType))->response()->setStatusCode(201);
    }

    public function show(int|string $dietType): DietTypeResource
    {
        $model = $this->dietTypeService->findById($dietType);
        Gate::authorize('view', $model);

        return new DietTypeResource($model);
    }

    public function update(UpdateDietTypeRequest $request, int|string $dietType): DietTypeResource
    {
        $model = $this->dietTypeService->findById($dietType);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            fn (): DietType => $this->dietTypeService->update($model, $request->validated()),
        );

        return new DietTypeResource($updated);
    }

    public function destroy(Request $request, int|string $dietType): JsonResponse
    {
        $model = $this->dietTypeService->findById($dietType);
        Gate::authorize('delete', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $this->runAsEditor(
            $legacyUserId,
            function () use ($model): void {
                $this->dietTypeService->delete($model);
            },
        );

        return response()->json([
            'message' => 'Asuhan gizi berhasil dihapus',
        ]);
    }
}
