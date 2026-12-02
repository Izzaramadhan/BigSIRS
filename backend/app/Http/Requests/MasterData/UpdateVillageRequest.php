<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateVillageRequest extends VillageFormRequest
{
    protected function targetVillageId(): mixed
    {
        $param = $this->route('village');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
