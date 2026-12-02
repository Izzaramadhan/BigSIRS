<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\DistrictAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesSimrsReferenceIndex;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreDistrictRequest;
use App\Http\Requests\MasterData\UpdateDistrictRequest;
use App\Http\Resources\MasterData\DistrictResource;
use App\Models\District;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class DistrictController extends Controller
{
    use HandlesSimrsReferenceIndex;

    /**
     * @var array<string, string>
     */
    private const array SORT_COLUMNS = [
        'id' => 'id',
        'code' => 'kode_kecamatan',
        'kode_kecamatan' => 'kode_kecamatan',
        'name' => 'nama',
        'nama' => 'nama',
        'regency_id' => 'id_kabupaten',
        'id_kabupaten' => 'id_kabupaten',
        'is_active' => 'status',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', District::class);

        $query = District::query()->with('regency');

        if ($request->filled('regency_id')) {
            $query->where('id_kabupaten', (string) $request->input('regency_id'));
        }

        if ($request->filled('province_id')) {
            $provinceId = (string) $request->input('province_id');
            $query->whereHas('regency', static fn (Builder $rq) => $rq->where('id_provinsi', $provinceId));
        }

        $query = $this->applySimrsListQuery(
            $query,
            $request,
            self::SORT_COLUMNS,
            'nama',
            1,
            0,
        );

        return $this->respondSimrsCollection($query, $request, DistrictResource::class);
    }

    public function store(StoreDistrictRequest $request, DistrictAction $action): JsonResponse
    {
        Gate::authorize('create', District::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $district = $this->runAsEditor(
            $legacyUserId,
            static fn (): District => $action->store($request->validated()),
        );

        return (new DistrictResource($district->load('regency')))->response()->setStatusCode(201);
    }

    public function show(int|string $district): DistrictResource
    {
        $model = District::with('regency')->findOrFail($district);
        Gate::authorize('view', $model);

        return new DistrictResource($model);
    }

    public function update(UpdateDistrictRequest $request, int|string $district, DistrictAction $action): DistrictResource
    {
        $model = District::findOrFail($district);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): District => $action->update($model, $request->validated()),
        );

        return new DistrictResource($updated->load('regency'));
    }

    public function destroy(Request $request, int|string $district, DistrictAction $action): Response
    {
        $model = District::findOrFail($district);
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
