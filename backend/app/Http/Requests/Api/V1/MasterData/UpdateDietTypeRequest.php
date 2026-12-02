<?php

namespace App\Http\Requests\Api\V1\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateDietTypeRequest extends DietTypeFormRequest
{
    protected function targetDietTypeId(): mixed
    {
        $param = $this->route('diet_type');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
