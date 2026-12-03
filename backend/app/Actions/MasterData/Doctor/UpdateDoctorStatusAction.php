<?php

namespace App\Actions\MasterData\Doctor;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Doctor;
use App\Support\SimrsSdmConnection;

final class UpdateDoctorStatusAction
{
    public function handle(Doctor $doctor, bool $isActive): Doctor
    {
        return SimrsSdmConnection::transactionFor('ref_dokter', function () use ($doctor, $isActive): Doctor {
            $locked = Doctor::query()
                ->whereKey($doctor->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->fill([
                'status' => ActiveFlag::fromBool($isActive)->value,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $locked->save();

            return $locked->load(['person.education', 'person.occupation', 'employee.position', 'specialization']);
        });
    }
}
