<?php

namespace App\Actions\MasterData\Employee;

use App\Actions\MasterData\Sdm\UpsertMasterPersonAction;
use App\Models\Employee;
use App\Support\SimrsSdmConnection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class UpdateEmployeeAction
{
    public function __construct(
        private readonly UpsertMasterPersonAction $personUpsert,
    ) {}

    /**
     * Perbarui data Pegawai (`master_person_index` + `ref_pegawai`) dalam satu transaksi.
     *
     * @param  array{person: array<string, mixed>, employee: array<string, mixed>, profession: ?string, remove_signature: bool}  $payload
     */
    public function handle(Employee $employee, array $payload, ?UploadedFile $signature = null): Employee
    {
        $newPath = $signature !== null ? $signature->store('signatures/employees', 'public') : null;
        $oldPathToDelete = null;

        try {
            $updated = SimrsSdmConnection::transactionFor('ref_pegawai', function () use ($employee, $payload, $newPath, &$oldPathToDelete): Employee {
                $locked = Employee::query()
                    ->with('person')
                    ->whereKey($employee->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $person = $this->personUpsert->upsert($locked->person, $payload['person'], $locked->person->jenis_person ?? 'karyawan');
                $positionId = $this->personUpsert->resolvePositionId(
                    $payload['employee']['id_jabatan'] ?? $locked->id_jabatan,
                    $payload['profession'] ?? null,
                );

                $signaturePath = $locked->ttd;
                if ($newPath !== null) {
                    $oldPathToDelete = $locked->ttd;
                    $signaturePath = $newPath;
                } elseif ($payload['remove_signature']) {
                    $oldPathToDelete = $locked->ttd;
                    $signaturePath = null;
                }

                $locked->fill([
                    'id_mpi' => $person->id,
                    'nip' => $payload['employee']['nip'] ?? null,
                    'id_jabatan' => $positionId,
                    'status' => $payload['employee']['status'],
                    'ttd' => $signaturePath,
                    'updated_at' => now()->format('Y-m-d H:i:s'),
                ]);
                $locked->save();

                return $locked->load(['person.education', 'person.occupation', 'position']);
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
