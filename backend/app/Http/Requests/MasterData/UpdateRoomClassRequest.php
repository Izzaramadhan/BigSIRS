<?php

namespace App\Http\Requests\MasterData;

use Illuminate\Database\Eloquent\Model;

class UpdateRoomClassRequest extends RoomClassFormRequest
{
    protected function targetRoomClassId(): mixed
    {
        $param = $this->route('room_class') ?? $this->route('id');

        return $param instanceof Model ? $param->getKey() : $param;
    }
}
