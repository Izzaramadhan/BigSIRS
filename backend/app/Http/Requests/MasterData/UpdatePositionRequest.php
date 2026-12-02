<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdatePositionRequest extends PositionFormRequest
{
    protected function targetPositionId(): mixed
    {
        $param = $this->route('position');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
