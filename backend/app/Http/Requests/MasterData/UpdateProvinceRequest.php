<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateProvinceRequest extends ProvinceFormRequest
{
    protected function targetProvinceId(): mixed
    {
        $param = $this->route('province');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
