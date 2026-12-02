<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateBuildingRequest extends BuildingFormRequest
{
    protected function targetBuildingId(): mixed
    {
        $param = $this->route('building');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
