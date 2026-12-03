<?php

namespace App\Actions\MasterData\Doctor;

use App\Actions\MasterData\Sdm\UpsertMasterPersonAction;
use App\Models\Employee;
use App\Models\MasterData\Doctor;
use App\Support\SimrsSdmConnection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class UpdateDoctorAction
{
    public function __construct(
        private readonly UpsertMasterPersonAction $personUpsert,
    ) {}

    /**
     * Perbarui data dokter (`master_person_index` + `ref_dokter`) dengan menjaga kolom parsial yang tidak dikirim.
     *
     * @param  array{employee_id: ?int, person: array<string, mixed>, doctor: array<string, mixed>, remove_signature: bool}  $payload
     */
    public function handle(Doctor $doctor, array $payload, ?UploadedFile $signature = null): Doctor
    {
        $newPath = $signature !== null ? $signature->store('signatures/doctors', 'public') : null;
        $oldPathToDelete = null;

        try {
            $updated = SimrsSdmConnection::transactionFor('ref_dokter', function () use ($doctor, $payload, $newPath, &$oldPathToDelete): Doctor {
                $locked = Doctor::query()
                    ->with(['person', 'employee'])
                    ->whereKey($doctor->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $mpiId = $locked->id_mpi;
                $existingPerson = $locked->person;

                if ($payload['employee_id'] !== null && $payload['employee_id'] !== $locked->employee?->id) {
                    $newEmployee = Employee::withoutGlobalScopes()
                        ->with('person')
                        ->whereKey($payload['employee_id'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (
                        $newEmployee->id_mpi !== null
                        && Doctor::query()->where('id_mpi', $newEmployee->id_mpi)->where('id', '!=', $locked->id)->exists()
                    ) {
                        throw ValidationException::withMessages([
                            'employee_id' => ['Pegawai ini sudah terdaftar sebagai dokter.'],
                        ]);
                    }

                    $existingPerson = $newEmployee->person;
                    $mpiId = $newEmployee->id_mpi;
                }

                $person = $this->personUpsert->upsert($existingPerson, $payload['person'], 'dokter');
                $mpiId = (int) $person->id;

                $signaturePath = $locked->ttd;
                if ($newPath !== null) {
                    $oldPathToDelete = $locked->ttd;
                    $signaturePath = $newPath;
                } elseif ($payload['remove_signature']) {
                    $oldPathToDelete = $locked->ttd;
                    $signaturePath = null;
                }

                $locked->fill(SimrsSdmConnection::filterWritableColumns('ref_dokter', [
                    ...$payload['doctor'],
                    'id_mpi' => $mpiId,
                    'ttd' => $signaturePath,
                    'updated_at' => now()->format('Y-m-d H:i:s'),
                ]));
                $locked->save();

                return $locked->load(['person.education', 'person.occupation', 'employee.position', 'specialization']);
            });
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                Storage::disk('public')->delete($newPath);
            }

            throw $exception;
        }

        if (is_string($oldPathToDelete) && $oldPathToDelete !== '' && $oldPathToDelete !== $newPath) {
            Storage::disk('public')->delete($oldPathToDelete);
        }

        return $updated;
    }
}
