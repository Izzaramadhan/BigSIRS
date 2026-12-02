<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MasterData\ServiceTypeRequest;
use App\Http\Resources\Api\V1\MasterData\ServiceTypeResource;
use App\Models\ServiceType;
use App\Services\MasterData\ServiceTypeService;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ServiceTypeController extends Controller
{
    use RunsAsEditor;

    public function __construct(
        private readonly ServiceTypeService $service,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ServiceType::class);

        $result = $this->service->list([
            'search' => $request->input('search'),
            'is_active' => $request->input('is_active'),
            'sort_by' => $request->input('sort_by', 'nama'),
            'sort_dir' => $request->input('sort_dir', 'asc'),
            'per_page' => $request->input('per_page', 15),
            'all' => $request->boolean('all'),
        ]);

        if ($result instanceof LengthAwarePaginator) {
            return ServiceTypeResource::collection($result);
        }

        return ServiceTypeResource::collection($result);
    }

    public function store(ServiceTypeRequest $request): JsonResponse
    {
        Gate::authorize('create', ServiceType::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $serviceType = $this->runAsEditor(
            $legacyUserId,
            fn (): ServiceType => $this->service->create($request->validated()),
        );

        return (new ServiceTypeResource($serviceType))->response()->setStatusCode(201);
    }

    public function show(int|string $serviceType): ServiceTypeResource
    {
        $model = $this->service->findById($serviceType);
        Gate::authorize('view', $model);

        return new ServiceTypeResource($model);
    }

    public function update(ServiceTypeRequest $request, int|string $serviceType): ServiceTypeResource
    {
        $model = $this->service->findById($serviceType);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            fn (): ServiceType => $this->service->update($model, $request->validated()),
        );

        return new ServiceTypeResource($updated);
    }

    public function destroy(Request $request, int|string $serviceType): JsonResponse
    {
        $model = $this->service->findById($serviceType);
        Gate::authorize('delete', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $this->runAsEditor(
            $legacyUserId,
            function () use ($model): void {
                $this->service->delete($model);
            },
        );

        return response()->json(null, 204);
    }
}
