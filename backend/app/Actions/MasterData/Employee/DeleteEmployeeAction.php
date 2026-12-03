<?php

namespace App\Actions\MasterData\Employee;

use App\Models\Employee;
use App\Support\SimrsSdmConnection;

final class DeleteEmployeeAction
{
    public function handle(Employee $employee): void
    {
        SimrsSdmConnection::transactionFor('ref_pegawai', function () use ($employee): void {
            $locked = Employee::query()
                ->whereKey($employee->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->delete();
        });
    }
}
