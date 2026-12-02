<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateBedRequest extends BedFormRequest
{
    protected function targetBedId(): mixed
    {
        $param = $this->route('bed');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
