<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\RegencyAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesSimrsReferenceIndex;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreRegencyRequest;
use App\Http\Requests\MasterData\UpdateRegencyRequest;
use App\Http\Resources\MasterData\RegencyResource;
use App\Models\Regency;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class RegencyController extends Controller
{
    use HandlesSimrsReferenceIndex;

    /**
     * @var array<string, string>
     */
    private const array SORT_COLUMNS = [
        'id' => 'id',
        'code' => 'kode_kabupaten',
        'kode_kabupaten' => 'kode_kabupaten',
        'name' => 'nama',
        'nama' => 'nama',
        'province_id' => 'id_provinsi',
        'id_provinsi' => 'id_provinsi',
        'is_active' => 'status',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Regency::class);

        $query = Regency::query()->with('province');

        if ($request->filled('province_id')) {
            $query->where('id_provinsi', (string) $request->input('province_id'));
        }

        $query = $this->applySimrsListQuery(
            $query,
            $request,
            self::SORT_COLUMNS,
            'nama',
            1,
            0,
        );

        return $this->respondSimrsCollection($query, $request, RegencyResource::class);
    }

    public function store(StoreRegencyRequest $request, RegencyAction $action): JsonResponse
    {
        Gate::authorize('create', Regency::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $regency = $this->runAsEditor(
            $legacyUserId,
            static fn (): Regency => $action->store($request->validated()),
        );

        return (new RegencyResource($regency->load('province')))->response()->setStatusCode(201);
    }

    public function show(int|string $regency): RegencyResource
    {
        $model = Regency::with('province')->findOrFail($regency);
        Gate::authorize('view', $model);

        return new RegencyResource($model);
    }

    public function update(UpdateRegencyRequest $request, int|string $regency, RegencyAction $action): RegencyResource
    {
        $model = Regency::findOrFail($regency);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Regency => $action->update($model, $request->validated()),
        );

        return new RegencyResource($updated->load('province'));
    }

    public function destroy(Request $request, int|string $regency, RegencyAction $action): Response
    {
        $model = Regency::findOrFail($regency);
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
