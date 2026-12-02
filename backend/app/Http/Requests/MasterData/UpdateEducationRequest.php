<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateEducationRequest extends EducationFormRequest
{
    protected function targetEducationId(): mixed
    {
        $param = $this->route('education');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
