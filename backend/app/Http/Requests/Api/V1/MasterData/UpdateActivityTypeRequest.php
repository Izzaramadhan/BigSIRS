<?php

namespace App\Http\Requests\Api\V1\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateActivityTypeRequest extends ActivityTypeFormRequest
{
    protected function targetActivityTypeId(): mixed
    {
        $param = $this->route('activity_type');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
