<?php

namespace App\Http\Requests;

use App\Http\Requests\MasterData\PolyclinicFormRequest;
use Illuminate\Database\Eloquent\Model;

class UpdatePolyclinicRequest extends PolyclinicFormRequest
{
    protected function targetPolyclinicId(): mixed
    {
        $param = $this->route('polyclinic');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
