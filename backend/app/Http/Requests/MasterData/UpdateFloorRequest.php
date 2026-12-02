<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateFloorRequest extends FloorFormRequest
{
    protected function targetFloorId(): mixed
    {
        $param = $this->route('floor');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
