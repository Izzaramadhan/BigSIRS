<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateRoomRequest extends RoomFormRequest
{
    protected function targetRoomId(): mixed
    {
        $param = $this->route('room');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
