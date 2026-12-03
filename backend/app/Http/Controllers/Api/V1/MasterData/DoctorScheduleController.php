<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\DoctorSchedule\DeleteDoctorScheduleAction;
use App\Actions\MasterData\DoctorSchedule\StoreDoctorScheduleAction;
use App\Actions\MasterData\DoctorSchedule\UpdateDoctorScheduleAction;
use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ListDoctorSchedulesRequest;
use App\Http\Requests\MasterData\StoreDoctorScheduleRequest;
use App\Http\Requests\MasterData\UpdateDoctorScheduleRequest;
use App\Http\Resources\MasterData\DoctorScheduleResource;
use App\Models\MasterData\DoctorSchedule;
use App\Support\ResolvesLegacyAuditUser;
use App\Support\SimrsSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class DoctorScheduleController extends Controller
{
    use RunsAsEditor;

    /**
     * Daftar jadwal praktik dokter dari tabel kanonik SIMRS `trx_jadwal_dokter`.
     */
    public function index(ListDoctorSchedulesRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', DoctorSchedule::class);

        $sort = $request->scheduleSort(defaultColumn: 'id', defaultDirection: 'desc');
        $query = DoctorSchedule::with(['doctor.person', 'doctor.specialization', 'polyclinic']);

        if (($doctorId = $request->doctorId()) !== null) {
            $query->where('id_dokter', $doctorId);
        }

        if (($polyclinicId = $request->polyclinicId()) !== null) {
            $query->where('id_poliklinik', $polyclinicId);
        }

        if (($dayOfWeek = $request->dayOfWeek()) !== null) {
            $query->whereDayIndex($dayOfWeek);
        }

        if (($holidayFilter = $request->holidayFilter()) !== null) {
            $query->where('libur', $holidayFilter ? 1 : 0);
        }

        if (($search = $request->searchTerm()) !== null) {
            $like = SimrsSearch::pattern($search);
            if ($like !== null) {
                $query->where(function (Builder $q) use ($like): void {
                    $q->whereRaw("hari_praktik LIKE ? ESCAPE '!'", [$like])
                        ->orWhereHas('doctor.person', static fn (Builder $p) => $p->whereRaw("nama LIKE ? ESCAPE '!'", [$like]))
                        ->orWhereHas('polyclinic', static fn (Builder $poly) => $poly->whereRaw("nama LIKE ? ESCAPE '!'", [$like]));
                });
            }
        }

        $query->orderBy($sort['column'], $sort['direction']);
        if ($sort['column'] !== 'id') {
            $query->orderBy('id', 'desc');
        }

        if ($request->wantsAllRecords()) {
            return DoctorScheduleResource::collection($query->get());
        }

        return DoctorScheduleResource::collection(
            $query->paginate($request->perPage())
        );
    }

    /**
     * Rekap jadwal praktik terurut (tanpa paginasi).
     */
    public function recap(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', DoctorSchedule::class);

        $schedules = DoctorSchedule::with(['doctor.person', 'doctor.specialization', 'polyclinic'])
            ->orderBy('id_poliklinik')
            ->orderBy('id_dokter')
            ->orderBy('index_hari')
            ->orderBy('jam_mulai')
            ->get();

        return DoctorScheduleResource::collection($schedules);
    }

    /**
     * Simpan jadwal praktik dokter baru.
     */
    public function store(StoreDoctorScheduleRequest $request, StoreDoctorScheduleAction $action): JsonResponse
    {
        Gate::authorize('create', DoctorSchedule::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $schedule = $this->runAsEditor(
            $legacyUserId,
            static fn (): DoctorSchedule => $action->handle($request->toColumns()),
        );

        return (new DoctorScheduleResource($schedule))
            ->additional(['message' => 'Jadwal praktik dokter berhasil ditambahkan.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Detail jadwal praktik dokter.
     */
    public function show(int|string $doctorSchedule): DoctorScheduleResource
    {
        Gate::authorize('view', DoctorSchedule::class);

        $model = DoctorSchedule::with(['doctor.person', 'doctor.specialization', 'polyclinic'])
            ->findOrFail($doctorSchedule);

        return new DoctorScheduleResource($model);
    }

    /**
     * Perbarui jadwal praktik dokter.
     */
    public function update(
        UpdateDoctorScheduleRequest $request,
        int|string $doctorSchedule,
        UpdateDoctorScheduleAction $action,
    ): DoctorScheduleResource {
        $model = DoctorSchedule::findOrFail($doctorSchedule);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): DoctorSchedule => $action->handle($model, $request->toColumns()),
        );

        return (new DoctorScheduleResource($updated))
            ->additional(['message' => 'Jadwal praktik dokter berhasil diperbarui.']);
    }

    /**
     * Soft delete jadwal praktik dokter pada `trx_jadwal_dokter`.
     */
    public function destroy(Request $request, int|string $doctorSchedule, DeleteDoctorScheduleAction $action): Response
    {
        $model = DoctorSchedule::findOrFail($doctorSchedule);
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
