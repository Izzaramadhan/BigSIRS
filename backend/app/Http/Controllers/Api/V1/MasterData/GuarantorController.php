<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\GuarantorAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\HandlesSimrsReferenceIndex;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreGuarantorRequest;
use App\Http\Requests\UpdateGuarantorRequest;
use App\Http\Requests\UpdateGuarantorStatusRequest;
use App\Http\Resources\GuarantorResource;
use App\Models\Guarantor;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class GuarantorController extends Controller
{
    use HandlesSimrsReferenceIndex;

    /**
     * @var array<string, string>
     */
    private const array SORT_COLUMNS = [
        'id' => 'id',
        'code' => 'kode',
        'kode' => 'kode',
        'name' => 'jenis_asuransi',
        'jenis_asuransi' => 'jenis_asuransi',
        'type' => 'type',
        'is_government' => 'pemerintah',
        'is_active' => 'status',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Guarantor::class);

        $query = Guarantor::query();

        if ($request->filled('type') && $request->input('type') !== 'all') {
            $query->whereIn('type', Guarantor::typeFilterValues((string) $request->input('type')));
        }

        if ($request->has('is_government') && $request->input('is_government') !== '' && $request->input('is_government') !== 'all') {
            $isGov = filter_var($request->input('is_government'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
            if ($isGov !== null) {
                $query->where('pemerintah', $isGov);
            }
        }

        $query = $this->applySimrsListQuery(
            $query,
            $request,
            self::SORT_COLUMNS,
            'jenis_asuransi',
            1,
            0,
        );

        return $this->respondSimrsCollection($query, $request, GuarantorResource::class);
    }

    public function store(StoreGuarantorRequest $request, GuarantorAction $action): JsonResponse
    {
        Gate::authorize('create', Guarantor::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $guarantor = $this->runAsEditor(
            $legacyUserId,
            static fn (): Guarantor => $action->store($request->validated()),
        );

        return (new GuarantorResource($guarantor))->response()->setStatusCode(201);
    }

    public function show(int|string $guarantor): GuarantorResource
    {
        $model = Guarantor::findOrFail($guarantor);
        Gate::authorize('view', $model);

        return new GuarantorResource($model);
    }

    public function update(UpdateGuarantorRequest $request, int|string $guarantor, GuarantorAction $action): GuarantorResource
    {
        $model = Guarantor::findOrFail($guarantor);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Guarantor => $action->update($model, $request->validated()),
        );

        return new GuarantorResource($updated);
    }

    public function status(UpdateGuarantorStatusRequest $request, int|string $guarantor, GuarantorAction $action): GuarantorResource
    {
        $model = Guarantor::findOrFail($guarantor);
        Gate::authorize('update', $model);

        $validated = $request->validated();
        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Guarantor => $action->updateStatus($model, (bool) $validated['is_active']),
        );

        return new GuarantorResource($updated);
    }

    public function destroy(Request $request, int|string $guarantor, GuarantorAction $action): Response
    {
        $model = Guarantor::findOrFail($guarantor);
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
