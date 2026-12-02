<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateDistrictRequest extends DistrictFormRequest
{
    protected function targetDistrictId(): mixed
    {
        $param = $this->route('district');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
