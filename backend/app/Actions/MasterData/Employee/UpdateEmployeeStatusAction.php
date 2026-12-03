<?php

namespace App\Actions\MasterData\Employee;

use App\Enums\ActiveFlag;
use App\Models\Employee;
use App\Support\SimrsSdmConnection;

final class UpdateEmployeeStatusAction
{
    public function handle(Employee $employee, bool $isActive): Employee
    {
        return SimrsSdmConnection::transactionFor('ref_pegawai', function () use ($employee, $isActive): Employee {
            $locked = Employee::query()
                ->whereKey($employee->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->fill([
                'status' => ActiveFlag::fromBool($isActive)->value,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $locked->save();

            return $locked->load(['person.education', 'person.occupation', 'position']);
        });
    }
}
