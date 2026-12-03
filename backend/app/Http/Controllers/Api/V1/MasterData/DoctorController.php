<?php

namespace App\Http\Controllers\Api\V1\MasterData;

use App\Actions\MasterData\Doctor\DeleteDoctorAction;
use App\Actions\MasterData\Doctor\StoreDoctorAction;
use App\Actions\MasterData\Doctor\UpdateDoctorAction;
use App\Actions\MasterData\Doctor\UpdateDoctorStatusAction;
use App\Enums\ActiveFlag;
use App\Http\Controllers\Api\V1\MasterData\Concerns\AuthorizesMasterDataLookup;
use App\Http\Controllers\Api\V1\MasterData\Concerns\RunsAsEditor;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ListDoctorsRequest;
use App\Http\Requests\MasterData\StoreDoctorRequest;
use App\Http\Requests\MasterData\UpdateDoctorRequest;
use App\Http\Requests\MasterData\UpdateDoctorStatusRequest;
use App\Http\Resources\MasterData\DoctorLookupResource;
use App\Http\Resources\MasterData\DoctorResource;
use App\Models\MasterData\Doctor;
use App\Models\MasterData\DoctorSchedule;
use App\Support\ResolvesLegacyAuditUser;
use DateTime;
use DateTimeZone;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class DoctorController extends Controller
{
    use AuthorizesMasterDataLookup;
    use RunsAsEditor;

    /**
     * Daftar dokter (untuk tabel Master Data) atau opsi dokter terjadwal (`/api/v1/lookups/doctors`).
     */
    public function index(ListDoctorsRequest $request): AnonymousResourceCollection
    {
        $this->authorizeMasterDataIndex($request, Doctor::class);

        if ($request->is('api/v1/lookups/*')) {
            return $this->lookupResponse($request);
        }

        $sort = $request->doctorSort();
        $query = Doctor::query()
            ->with(['person', 'employee.position', 'specialization'])
            ->leftJoin('master_person_index as mpi', 'ref_dokter.id_mpi', '=', 'mpi.id')
            ->select('ref_dokter.*');

        if (($search = $request->searchTerm()) !== null) {
            $query->search($search);
        }

        if (($specializationId = $request->specializationId()) !== null) {
            $query->where('ref_dokter.id_spesialisasi', $specializationId);
        }

        if (($activeFilter = $request->activeFilter()) !== null) {
            $query->where('ref_dokter.status', ActiveFlag::fromBool($activeFilter)->value);
        }

        if ($sort['column'] === 'person_name') {
            $query->orderBy('mpi.nama', $sort['direction']);
        } else {
            $query->orderBy($sort['column'], $sort['direction']);
        }

        if ($request->wantsAllRecords()) {
            return DoctorResource::collection($query->get());
        }

        return DoctorResource::collection(
            $query->paginate($request->perPage(10))
        );
    }

    /**
     * Endpoint lookup/dropdown dokter non-PII dengan filter jadwal & poliklinik.
     */
    public function lookup(ListDoctorsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewOptions', Doctor::class);

        return $this->lookupResponse($request);
    }

    /**
     * Simpan dokter baru ke `master_person_index`, `ref_pegawai`, dan `ref_dokter`.
     */
    public function store(StoreDoctorRequest $request, StoreDoctorAction $action): JsonResponse
    {
        Gate::authorize('create', Doctor::class);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $doctor = $this->runAsEditor(
            $legacyUserId,
            static fn (): Doctor => $action->handle($request->toPayloads(), $request->file('signature')),
        );

        return (new DoctorResource($doctor))
            ->additional(['message' => 'Data dokter berhasil ditambahkan.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Detail profil dokter.
     */
    public function show(int|string $doctor): DoctorResource
    {
        $model = Doctor::with(['person.education', 'person.occupation', 'employee.position', 'specialization'])
            ->findOrFail($doctor);
        Gate::authorize('view', $model);

        return new DoctorResource($model);
    }

    /**
     * Perbarui profil dokter.
     */
    public function update(UpdateDoctorRequest $request, int|string $doctor, UpdateDoctorAction $action): DoctorResource
    {
        $model = Doctor::findOrFail($doctor);
        Gate::authorize('update', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Doctor => $action->handle($model, $request->toPayloads(), $request->file('signature')),
        );

        return (new DoctorResource($updated))
            ->additional(['message' => 'Data dokter berhasil diperbarui.']);
    }

    /**
     * Ubah status aktif dokter.
     */
    public function updateStatus(
        UpdateDoctorStatusRequest $request,
        int|string $doctor,
        UpdateDoctorStatusAction $action,
    ): DoctorResource {
        $model = Doctor::findOrFail($doctor);
        Gate::authorize('updateStatus', $model);

        $legacyUserId = ResolvesLegacyAuditUser::resolve($request);
        $updated = $this->runAsEditor(
            $legacyUserId,
            static fn (): Doctor => $action->handle($model, $request->boolean('is_active')),
        );

        return (new DoctorResource($updated))
            ->additional(['message' => 'Status dokter berhasil diperbarui.']);
    }

    /**
     * Soft delete dokter setelah memeriksa tidak ada jadwal praktik aktif.
     */
    public function destroy(Request $request, int|string $doctor, DeleteDoctorAction $action): Response
    {
        $model = Doctor::findOrFail($doctor);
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

    private function lookupResponse(ListDoctorsRequest $request): AnonymousResourceCollection
    {
        $query = Doctor::query()
            ->with(['person', 'specialization'])
            ->leftJoin('master_person_index as mpi', 'ref_dokter.id_mpi', '=', 'mpi.id')
            ->select('ref_dokter.*');

        if (($search = $request->searchTerm()) !== null) {
            $query->search($search);
        }

        $requestedIds = $request->requestedIds();
        $activeFilter = $request->activeFilter(isLookup: true);
        if ($activeFilter !== null) {
            $flag = ActiveFlag::fromBool($activeFilter)->value;
            $query->where(function ($q) use ($flag, $requestedIds): void {
                $q->where('ref_dokter.status', $flag);
                if ($requestedIds !== []) {
                    $q->orWhereIn('ref_dokter.id', $requestedIds);
                }
            });
        } elseif ($requestedIds !== []) {
            $query->whereIn('ref_dokter.id', $requestedIds);
        }

        $metaInfo = [];
        if (($polyclinicId = $request->polyclinicId()) !== null) {
            $baseScheduleQuery = DoctorSchedule::query()
                ->where('id_poliklinik', $polyclinicId)
                ->where('libur', 0);

            $totalAssignedDoctors = (clone $baseScheduleQuery)->distinct('id_dokter')->count('id_dokter');
            $metaInfo['polyclinic_id'] = $polyclinicId;
            $metaInfo['total_assigned_doctors'] = $totalAssignedDoctors;
            $metaInfo['has_assigned_doctors'] = $totalAssignedDoctors > 0;

            if ($totalAssignedDoctors === 0) {
                $query->whereRaw('1 = 0');
                $metaInfo['available_on_schedule'] = 0;
            } else {
                $scheduleQuery = clone $baseScheduleQuery;
                if (($date = $request->scheduleDate()) !== null) {
                    $dt = $this->parseJakartaDate($date);
                    $formattedDate = $dt->format('Y-m-d');
                    $dayIndex = (int) $dt->format('N');
                    $dayName = DoctorSchedule::dayNameFromIndex($dayIndex);

                    $metaInfo['query_date'] = $formattedDate;
                    $metaInfo['query_day'] = $dayName;

                    $scheduleQuery->where(function ($q) use ($formattedDate): void {
                        $q->whereNull('tanggal_mulai_libur')
                            ->orWhere('tanggal_mulai_libur', '>', $formattedDate)
                            ->orWhere('tanggal_selesai_libur', '<', $formattedDate);
                    });

                    $scheduleQuery->whereDayIndex($dayIndex);
                }

                $doctorIds = $scheduleQuery->pluck('id_dokter')->filter()->unique()->values()->all();
                $metaInfo['available_on_schedule'] = count($doctorIds);

                if ($doctorIds === []) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('ref_dokter.id', $doctorIds);
                }
            }
        }

        $query->orderBy('mpi.nama', 'asc');
        $doctors = $query->paginate($request->perPage(20));

        $collection = DoctorLookupResource::collection($doctors);
        if ($metaInfo !== []) {
            $collection->additional(['meta' => $metaInfo]);
        }

        return $collection;
    }

    private function parseJakartaDate(string $rawDate): DateTime
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})(?:\s+(\d{2}):(\d{2})(?::(\d{2}))?)?$/', $rawDate, $matches)) {
            $timePart = isset($matches[4])
                ? " {$matches[4]}:{$matches[5]}".(isset($matches[6]) ? ":{$matches[6]}" : ':00')
                : '';

            return new DateTime("{$matches[3]}-{$matches[2]}-{$matches[1]}{$timePart}", $tz);
        }

        try {
            return new DateTime($rawDate, $tz);
        } catch (Exception) {
            return new DateTime('now', $tz);
        }
    }
}
