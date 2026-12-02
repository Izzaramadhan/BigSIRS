<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateRegencyRequest extends RegencyFormRequest
{
    protected function targetRegencyId(): mixed
    {
        $param = $this->route('regency');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
