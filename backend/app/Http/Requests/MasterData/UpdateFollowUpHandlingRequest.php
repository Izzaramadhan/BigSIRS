<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateFollowUpHandlingRequest extends FollowUpHandlingFormRequest
{
    protected function targetFollowUpHandlingId(): mixed
    {
        $param = $this->route('follow_up_handling');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
