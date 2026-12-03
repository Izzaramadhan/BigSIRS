<?php

namespace App\Http\Requests;

use App\Http\Requests\MasterData\EmployeeFormRequest;
use App\Models\Employee;

class UpdateEmployeeRequest extends EmployeeFormRequest
{
    protected function targetEmployeeId(): mixed
    {
        $param = $this->route('employee');

        return $param instanceof Employee ? $param->getKey() : $param;
    }

    protected function targetMpiId(): mixed
    {
        $employeeId = $this->targetEmployeeId();
        if (! is_numeric($employeeId)) {
            return null;
        }

        return Employee::query()->whereKey((int) $employeeId)->value('id_mpi');
    }
}
