<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\VillageAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesSimrsReferenceIndex;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreVillageRequest;
use App\Http\Requests\MasterData\UpdateVillageRequest;
use App\Http\Resources\MasterData\VillageResource;
use App\Models\Village;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class VillageController extends Controller
{
    use HandlesSimrsReferenceIndex;

    /**
     * @var array<string, string>
     */
    private const array SORT_COLUMNS = [
        'id' => 'id',
        'code' => 'kode_kelurahan',
        'kode_kelurahan' => 'kode_kelurahan',
        'name' => 'nama',
        'nama' => 'nama',
        'district_id' => 'id_kecamatan',
        'id_kecamatan' => 'id_kecamatan',
        'is_active' => 'status',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Village::class);

        $query = Village::query()->with('district.regency');

        if ($request->filled('district_id')) {
            $query->where('id_kecamatan', (string) $request->input('district_id'));
        }

        if ($request->filled('regency_id')) {
            $regencyId = (string) $request->input('regency_id');
            $query->whereHas('district', static fn (Builder $dq) => $dq->where('id_kabupaten', $regencyId));
        }

        if ($request->filled('province_id')) {
            $provinceId = (string) $request->input('province_id');
            $query->whereHas('district.regency', static fn (Builder $rq) => $rq->where('id_provinsi', $provinceId));
        }

        $query = $this->applySimrsListQuery(
            $query,
            $request,
            self::SORT_COLUMNS,
            'nama',
            1,
            0,
        );

        return $this->respondSimrsCollection($query, $request, VillageResource::class);
    }

    public function store(StoreVillageRequest $request, VillageAction $action): JsonResponse
    {
        Gate::authorize('create', Village::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $village = $this->runAsEditor(
            $legacyUserId,
            static fn (): Village => $action->store($request->validated()),
        );

        return (new VillageResource($village->load('district.regency')))->response()->setStatusCode(201);
    }

    public function show(int|string $village): VillageResource
    {
        $model = Village::with('district.regency')->findOrFail($village);
        Gate::authorize('view', $model);

        return new VillageResource($model);
    }

    public function update(UpdateVillageRequest $request, int|string $village, VillageAction $action): VillageResource
    {
        $model = Village::findOrFail($village);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Village => $action->update($model, $request->validated()),
        );

        return new VillageResource($updated->load('district.regency'));
    }

    public function destroy(Request $request, int|string $village, VillageAction $action): Response
    {
        $model = Village::findOrFail($village);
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
