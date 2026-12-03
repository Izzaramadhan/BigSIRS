<?php

namespace App\Actions\MasterData\Doctor;

use App\Actions\MasterData\Sdm\UpsertMasterPersonAction;
use App\Enums\ActiveFlag;
use App\Models\Employee;
use App\Models\MasterData\Doctor;
use App\Support\DeletedMarker;
use App\Support\SimrsSdmConnection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class StoreDoctorAction
{
    public function __construct(
        private readonly UpsertMasterPersonAction $personUpsert,
    ) {}

    /**
     * Simpan dokter baru (`master_person_index` + `ref_pegawai` bila baru + `ref_dokter`).
     *
     * @param  array{employee_id: ?int, person: array<string, mixed>, doctor: array<string, mixed>}  $payload
     */
    public function handle(array $payload, ?UploadedFile $signature = null): Doctor
    {
        $storedPath = $signature !== null ? $signature->store('signatures/doctors', 'public') : null;

        try {
            return SimrsSdmConnection::transactionFor('ref_dokter', function () use ($payload, $storedPath): Doctor {
                $now = now()->format('Y-m-d H:i:s');
                $employeeId = $payload['employee_id'];
                $doctorStatus = $payload['doctor']['status'] ?? ActiveFlag::Active->value;

                if ($employeeId !== null) {
                    $employee = Employee::withoutGlobalScopes()
                        ->with('person')
                        ->whereKey($employeeId)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($employee->id_mpi !== null && Doctor::query()->where('id_mpi', $employee->id_mpi)->lockForUpdate()->exists()) {
                        throw ValidationException::withMessages([
                            'employee_id' => ['Pegawai ini sudah terdaftar sebagai dokter.'],
                        ]);
                    }

                    $person = $this->personUpsert->upsert($employee->person, $payload['person'], 'dokter');
                    if ($employee->id_mpi !== $person->id) {
                        $employee->id_mpi = $person->id;
                        $employee->save();
                    }
                    $mpiId = (int) $person->id;
                } else {
                    $person = $this->personUpsert->upsert(null, $payload['person'], 'dokter');
                    $mpiId = (int) $person->id;
                    $positionId = $this->personUpsert->resolvePositionId(null, 'Dokter');

                    Employee::create([
                        'id_mpi' => $mpiId,
                        'id_jabatan' => $positionId,
                        'status' => $doctorStatus,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $doctor = Doctor::create(SimrsSdmConnection::filterWritableColumns('ref_dokter', [
                    ...$payload['doctor'],
                    'id_mpi' => $mpiId,
                    'status' => $doctorStatus,
                    'ttd' => $storedPath,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
                ]));

                return $doctor->load(['person.education', 'person.occupation', 'employee.position', 'specialization']);
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('public')->delete($storedPath);
            }

            throw $exception;
        }
    }
}
