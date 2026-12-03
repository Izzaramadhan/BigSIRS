<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\Employee\DeleteEmployeeAction;
use App\Actions\MasterData\Employee\StoreEmployeeAction;
use App\Actions\MasterData\Employee\UpdateEmployeeAction;
use App\Actions\MasterData\Employee\UpdateEmployeeStatusAction;
use App\Enums\ActiveFlag;
use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ListEmployeesRequest;
use App\Http\Requests\MasterData\UpdateEmployeeStatusRequest;
use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Requests\UpdateEmployeeRequest;
use App\Http\Resources\MasterData\EmployeeResource;
use App\Models\Employee;
use App\Support\ResolvesLegacyAuditUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EmployeeController extends Controller
{
    use RunsAsEditor;

    /**
     * Daftar pegawai dari tabel kanonik SIMRS `ref_pegawai` + `master_person_index`.
     */
    public function index(ListEmployeesRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Employee::class);

        $sort = $request->employeeSort();
        $query = Employee::query()
            ->with(['person', 'position'])
            ->leftJoin('master_person_index as mpi', 'ref_pegawai.id_mpi', '=', 'mpi.id')
            ->select('ref_pegawai.*');

        if (($search = $request->searchTerm()) !== null) {
            $query->search($search);
        }

        if (($positionId = $request->positionId()) !== null) {
            $query->where('ref_pegawai.id_jabatan', $positionId);
        }

        if (($profession = $request->profession()) !== null) {
            $query->whereHas('position', function (Builder $posQuery) use ($profession): void {
                $posQuery->whereRaw('LOWER(TRIM(jabatan)) = ?', [mb_strtolower($profession)]);
            });
        }

        if (($activeFilter = $request->activeFilter()) !== null) {
            $query->where('ref_pegawai.status', ActiveFlag::fromBool($activeFilter)->value);
        }

        if ($request->excludeDoctors()) {
            $query->whereDoesntHave('doctor');
        }

        if ($sort['column'] === 'person_name') {
            $query->orderBy('mpi.nama', $sort['direction']);
        } else {
            $query->orderBy($sort['column'], $sort['direction']);
        }

        if ($request->wantsAllRecords()) {
            $items = $query->get()->map(
                static fn (Employee $employee): array => EmployeeResource::make($employee)->resolve($request)
            );

            return response()->json($items);
        }

        $paginator = $query->paginate($request->perPage());
        $paginator->through(
            static fn (Employee $employee): array => EmployeeResource::make($employee)->resolve($request)
        );

        return response()->json($paginator);
    }

    /**
     * Simpan data pegawai baru.
     */
    public function store(StoreEmployeeRequest $request, StoreEmployeeAction $action): JsonResponse
    {
        Gate::authorize('create', Employee::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $employee = $this->runAsEditor(
            $legacyUserId,
            static fn (): Employee => $action->handle($request->toPayloads(), $request->file('signature')),
        );

        return response()->json([
            'message' => 'Data Pegawai berhasil ditambahkan.',
            'data' => EmployeeResource::make($employee)->resolve($request),
        ], 201);
    }

    /**
     * Detail pegawai.
     */
    public function show(Request $request, int|string $employee): JsonResponse
    {
        Gate::authorize('view', Employee::class);

        $model = Employee::with(['person.education', 'person.occupation', 'position'])->findOrFail($employee);

        return response()->json(EmployeeResource::make($model)->resolve($request));
    }

    /**
     * Perbarui data pegawai.
     */
    public function update(UpdateEmployeeRequest $request, int|string $employee, UpdateEmployeeAction $action): JsonResponse
    {
        Gate::authorize('update', Employee::class);

        $model = Employee::findOrFail($employee);
        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Employee => $action->handle($model, $request->toPayloads(), $request->file('signature')),
        );

        return response()->json([
            'message' => 'Data Pegawai berhasil diperbarui.',
            'data' => EmployeeResource::make($updated)->resolve($request),
        ]);
    }

    /**
     * Perbarui status aktif pegawai.
     */
    public function updateStatus(
        UpdateEmployeeStatusRequest $request,
        int|string $employee,
        UpdateEmployeeStatusAction $action,
    ): JsonResponse {
        $model = Employee::findOrFail($employee);
        Gate::authorize('updateStatus', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Employee => $action->handle($model, $request->boolean('is_active')),
        );

        return response()->json([
            'message' => 'Status Pegawai berhasil diperbarui.',
            'data' => EmployeeResource::make($updated)->resolve($request),
        ]);
    }

    /**
     * Soft delete pegawai pada `ref_pegawai`.
     */
    public function destroy(Request $request, int|string $employee, DeleteEmployeeAction $action): JsonResponse
    {
        $model = Employee::findOrFail($employee);
        Gate::authorize('delete', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $this->runAsEditor(
            $legacyUserId,
            static function () use ($action, $model): void {
                $action->handle($model);
            },
        );

        return response()->json([
            'message' => 'Data Pegawai berhasil dihapus.',
        ]);
    }
}
