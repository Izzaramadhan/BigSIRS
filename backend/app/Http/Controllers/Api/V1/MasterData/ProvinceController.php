<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\ProvinceAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesSimrsReferenceIndex;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreProvinceRequest;
use App\Http\Requests\MasterData\UpdateProvinceRequest;
use App\Http\Resources\MasterData\ProvinceResource;
use App\Models\Province;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ProvinceController extends Controller
{
    use HandlesSimrsReferenceIndex;

    /**
     * @var array<string, string>
     */
    private const array SORT_COLUMNS = [
        'id' => 'id',
        'code' => 'kode_provinsi',
        'kode_provinsi' => 'kode_provinsi',
        'name' => 'nama',
        'nama' => 'nama',
        'is_active' => 'status',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Province::class);

        $query = $this->applySimrsListQuery(
            Province::query()->withCount('regencies'),
            $request,
            self::SORT_COLUMNS,
            'nama',
            1,
            0,
        );

        return $this->respondSimrsCollection($query, $request, ProvinceResource::class);
    }

    public function store(StoreProvinceRequest $request, ProvinceAction $action): JsonResponse
    {
        Gate::authorize('create', Province::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $province = $this->runAsEditor(
            $legacyUserId,
            static fn (): Province => $action->store($request->validated()),
        );

        return (new ProvinceResource($province))->response()->setStatusCode(201);
    }

    public function show(int|string $province): ProvinceResource
    {
        $model = Province::withCount('regencies')->findOrFail($province);
        Gate::authorize('view', $model);

        return new ProvinceResource($model);
    }

    public function update(UpdateProvinceRequest $request, int|string $province, ProvinceAction $action): ProvinceResource
    {
        $model = Province::findOrFail($province);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Province => $action->update($model, $request->validated()),
        );

        return new ProvinceResource($updated);
    }

    public function destroy(Request $request, int|string $province, ProvinceAction $action): Response
    {
        $model = Province::findOrFail($province);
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
