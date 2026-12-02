<?php

namespace App\Http\Requests;

use Illuminate\Database\Eloquent\Model;

class UpdateGuarantorRequest extends GuarantorFormRequest
{
    protected function targetGuarantorId(): mixed
    {
        $param = $this->route('guarantor');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
