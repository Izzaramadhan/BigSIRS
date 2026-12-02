<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateWardRequest extends WardFormRequest
{
    protected function targetWardId(): mixed
    {
        $param = $this->route('ward');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
