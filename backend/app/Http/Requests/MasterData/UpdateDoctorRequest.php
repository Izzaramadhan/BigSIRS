<?php

namespace App\Http\Requests\MasterData;

use App\Models\MasterData\Doctor;

class UpdateDoctorRequest extends DoctorFormRequest
{
    protected function targetDoctorId(): mixed
    {
        $param = $this->route('doctor');

        return $param instanceof Doctor ? $param->getKey() : $param;
    }

    protected function targetMpiId(): mixed
    {
        $doctorId = $this->targetDoctorId();
        if (is_numeric($doctorId)) {
            $doctorMpiId = Doctor::query()->whereKey((int) $doctorId)->value('id_mpi');
            if ($doctorMpiId !== null) {
                return (int) $doctorMpiId;
            }
        }

        return parent::targetMpiId();
    }
}
