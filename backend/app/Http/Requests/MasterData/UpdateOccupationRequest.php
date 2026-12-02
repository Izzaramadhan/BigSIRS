<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateOccupationRequest extends OccupationFormRequest
{
    protected function targetOccupationId(): mixed
    {
        $param = $this->route('occupation');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
