<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\EducationAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesSimrsReferenceIndex;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreEducationRequest;
use App\Http\Requests\MasterData\UpdateEducationRequest;
use App\Http\Resources\MasterData\EducationResource;
use App\Models\Education;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class EducationController extends Controller
{
    use HandlesSimrsReferenceIndex;

    /**
     * @var array<string, string>
     */
    private const array SORT_COLUMNS = [
        'id' => 'id',
        'name' => 'pendidikan',
        'pendidikan' => 'pendidikan',
        'is_active' => 'status',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Education::class);

        $query = $this->applySimrsListQuery(
            Education::query(),
            $request,
            self::SORT_COLUMNS,
            'id',
        );

        return $this->respondSimrsCollection($query, $request, EducationResource::class);
    }

    public function store(StoreEducationRequest $request, EducationAction $action): JsonResponse
    {
        Gate::authorize('create', Education::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $education = $this->runAsEditor(
            $legacyUserId,
            static fn (): Education => $action->store($request->validated()),
        );

        return (new EducationResource($education))->response()->setStatusCode(201);
    }

    public function show(int|string $education): EducationResource
    {
        $model = Education::findOrFail($education);
        Gate::authorize('view', $model);

        return new EducationResource($model);
    }

    public function update(UpdateEducationRequest $request, int|string $education, EducationAction $action): EducationResource
    {
        $model = Education::findOrFail($education);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Education => $action->update($model, $request->validated()),
        );

        return new EducationResource($updated);
    }

    public function destroy(Request $request, int|string $education, EducationAction $action): Response
    {
        $model = Education::findOrFail($education);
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
