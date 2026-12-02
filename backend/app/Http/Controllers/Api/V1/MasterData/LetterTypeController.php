<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MasterData\StoreLetterTypeRequest;
use App\Http\Requests\Api\V1\MasterData\UpdateLetterTypeRequest;
use App\Http\Resources\Api\V1\MasterData\LetterTypeResource;
use App\Models\LetterType;
use App\Services\MasterData\LetterTypeService;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class LetterTypeController extends Controller
{
    use RunsAsEditor;

    public function __construct(
        private readonly LetterTypeService $letterTypeService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', LetterType::class);

        $letterTypes = $this->letterTypeService->list([
            'search' => $request->input('search'),
            'is_active' => $request->input('is_active'),
            'sort_by' => $request->input('sort_by', 'nama'),
            'sort_dir' => $request->input('sort_dir', 'asc'),
            'per_page' => $request->input('per_page', 10),
            'all' => $request->boolean('all'),
        ]);

        return LetterTypeResource::collection($letterTypes);
    }

    public function store(StoreLetterTypeRequest $request): JsonResponse
    {
        Gate::authorize('create', LetterType::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $letterType = $this->runAsEditor(
            $legacyUserId,
            fn (): LetterType => $this->letterTypeService->create($request->validated()),
        );

        return (new LetterTypeResource($letterType))->response()->setStatusCode(201);
    }

    public function show(int|string $letterType): LetterTypeResource
    {
        $model = $this->letterTypeService->findById($letterType);
        Gate::authorize('view', $model);

        return new LetterTypeResource($model);
    }

    public function update(UpdateLetterTypeRequest $request, int|string $letterType): LetterTypeResource
    {
        $model = $this->letterTypeService->findById($letterType);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            fn (): LetterType => $this->letterTypeService->update($model, $request->validated()),
        );

        return new LetterTypeResource($updated);
    }

    public function updateStatus(Request $request, int|string $letterType): JsonResponse
    {
        $model = $this->letterTypeService->findById($letterType);
        Gate::authorize('update', $model);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            fn (): LetterType => $this->letterTypeService->updateStatus($model, (bool) $validated['is_active']),
        );

        return response()->json([
            'message' => 'Status surat berhasil diperbarui',
            'data' => new LetterTypeResource($updated),
        ]);
    }

    public function destroy(Request $request, int|string $letterType): JsonResponse
    {
        $model = $this->letterTypeService->findById($letterType);
        Gate::authorize('delete', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $this->runAsEditor(
            $legacyUserId,
            function () use ($model): void {
                $this->letterTypeService->delete($model);
            },
        );

        return response()->json([
            'message' => 'Surat berhasil dihapus',
        ]);
    }
}
