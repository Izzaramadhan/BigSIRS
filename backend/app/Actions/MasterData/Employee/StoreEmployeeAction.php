<?php

namespace App\Actions\MasterData\Employee;

use App\Actions\MasterData\Sdm\UpsertMasterPersonAction;
use App\Models\Employee;
use App\Support\SimrsSdmConnection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class StoreEmployeeAction
{
    public function __construct(
        private readonly UpsertMasterPersonAction $personUpsert,
    ) {}

    /**
     * Simpan data Pegawai baru (`master_person_index` + `ref_pegawai`) dalam satu transaksi.
     *
     * @param  array{person: array<string, mixed>, employee: array<string, mixed>, profession: ?string}  $payload
     */
    public function handle(array $payload, ?UploadedFile $signature = null): Employee
    {
        $storedPath = $signature !== null ? $signature->store('signatures/employees', 'public') : null;

        try {
            return SimrsSdmConnection::transactionFor('ref_pegawai', function () use ($payload, $storedPath): Employee {
                $now = now()->format('Y-m-d H:i:s');
                $person = $this->personUpsert->upsert(null, $payload['person'], 'karyawan');
                $positionId = $this->personUpsert->resolvePositionId(
                    $payload['employee']['id_jabatan'] ?? null,
                    $payload['profession'] ?? null,
                );

                $employee = Employee::create([
                    'id_mpi' => $person->id,
                    'nip' => $payload['employee']['nip'] ?? null,
                    'id_jabatan' => $positionId,
                    'status' => $payload['employee']['status'],
                    'ttd' => $storedPath,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return $employee->load(['person.education', 'person.occupation', 'position']);
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('public')->delete($storedPath);
            }

            throw $exception;
        }
    }
}
