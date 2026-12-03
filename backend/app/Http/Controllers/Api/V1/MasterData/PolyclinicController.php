<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\Polyclinic\DeletePolyclinicAction;
use App\Actions\MasterData\Polyclinic\StorePolyclinicAction;
use App\Actions\MasterData\Polyclinic\UpdatePolyclinicAction;
use App\Actions\MasterData\Polyclinic\UpdatePolyclinicStatusAction;
use App\Enums\ActiveFlag;
use App\Enums\ServiceType;
use App\Http\Controllers\Api\V1\MasterData\Concerns\AuthorizesMasterDataLookup;
use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ListPolyclinicsRequest;
use App\Http\Requests\StorePolyclinicRequest;
use App\Http\Requests\UpdatePolyclinicRequest;
use App\Http\Requests\UpdatePolyclinicStatusRequest;
use App\Http\Resources\PolyclinicResource;
use App\Models\Polyclinic;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class PolyclinicController extends Controller
{
    use AuthorizesMasterDataLookup;
    use RunsAsEditor;

    /**
     * Daftar poliklinik dari tabel kanonik SIMRS `ref_poliklinik`.
     */
    public function index(ListPolyclinicsRequest $request): AnonymousResourceCollection
    {
        $this->authorizeMasterDataIndex($request, Polyclinic::class);

        $isLookup = $request->is('api/v1/lookups/*');
        $sort = $request->polyclinicSort(
            defaultColumn: $isLookup ? 'nama' : 'created_at',
            defaultDirection: $isLookup ? 'asc' : 'desc',
        );

        $query = Polyclinic::with(Polyclinic::defaultEagerLoads());

        if (($search = $request->searchTerm()) !== null) {
            $query->search($search);
        }

        if (($serviceType = $request->serviceType()) !== null) {
            $query->where('jenis', $serviceType);
        }

        if (($activeFilter = $request->activeFilter()) !== null) {
            $query->where('status', ActiveFlag::fromBool($activeFilter)->value);
        } elseif ($isLookup) {
            $query->where('status', ActiveFlag::Active->value);
        }

        if ($request->parentOnly()) {
            $query->where(function ($q): void {
                $q->whereNull('parent_id')
                    ->orWhere('parent_id', '')
                    ->orWhere('parent_id', '0');
            });
        }

        if (($excludeId = $request->excludeId()) !== null) {
            $query->where('id', '!=', $excludeId);
        }

        $query->orderBy($sort['column'], $sort['direction']);

        if ($request->wantsAllRecords()) {
            return PolyclinicResource::collection($query->get());
        }

        if ($isLookup && ! $request->has('per_page')) {
            return PolyclinicResource::collection(
                $query->limit($request->lookupLimit())->get()
            );
        }

        return PolyclinicResource::collection(
            $query->paginate($request->perPage())
        );
    }

    /**
     * Kembalikan daftar jenis layanan resmi poliklinik.
     */
    public function serviceTypes(): JsonResponse
    {
        Gate::authorize('viewOptions', Polyclinic::class);

        $types = array_map(static fn (ServiceType $type): array => [
            'value' => $type->value,
            'label' => $type->label(),
        ], ServiceType::cases());

        return response()->json(['data' => $types]);
    }

    /**
     * Simpan poliklinik baru ke `ref_poliklinik`.
     */
    public function store(StorePolyclinicRequest $request, StorePolyclinicAction $action): JsonResponse
    {
        Gate::authorize('create', Polyclinic::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $polyclinic = $this->runAsEditor(
            $legacyUserId,
            static fn (): Polyclinic => $action->handle($request->toColumns()),
        );

        return (new PolyclinicResource($polyclinic))
            ->additional(['message' => 'Data Poliklinik berhasil ditambahkan.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Tampilkan detail poliklinik.
     */
    public function show(int|string $polyclinic): PolyclinicResource
    {
        Gate::authorize('view', Polyclinic::class);

        $model = Polyclinic::with(Polyclinic::defaultEagerLoads())->findOrFail($polyclinic);

        return new PolyclinicResource($model);
    }

    /**
     * Perbarui poliklinik pada `ref_poliklinik`.
     */
    public function update(UpdatePolyclinicRequest $request, int|string $polyclinic, UpdatePolyclinicAction $action): PolyclinicResource
    {
        Gate::authorize('update', Polyclinic::class);

        $model = Polyclinic::findOrFail($polyclinic);
        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Polyclinic => $action->handle($model, $request->toColumns()),
        );

        return (new PolyclinicResource($updated))
            ->additional(['message' => 'Data Poliklinik berhasil diperbarui.']);
    }

    /**
     * Perbarui status aktif poliklinik pada `ref_poliklinik`.
     */
    public function status(
        UpdatePolyclinicStatusRequest $request,
        int|string $polyclinic,
        UpdatePolyclinicStatusAction $action,
    ): PolyclinicResource {
        $model = Polyclinic::findOrFail($polyclinic);
        Gate::authorize('updateStatus', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Polyclinic => $action->handle($model, $request->boolean('is_active')),
        );

        return (new PolyclinicResource($updated))
            ->additional(['message' => 'Status Poliklinik berhasil diperbarui.']);
    }

    /**
     * Soft delete poliklinik dari `ref_poliklinik` setelah memeriksa dependensi aktif.
     */
    public function destroy(Request $request, int|string $polyclinic, DeletePolyclinicAction $action): Response
    {
        $model = Polyclinic::findOrFail($polyclinic);
        Gate::authorize('delete', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $this->runAsEditor(
            $legacyUserId,
            static function () use ($action, $model): void {
                $action->handle($model);
            },
        );

        return response()->noContent();
    }
}
