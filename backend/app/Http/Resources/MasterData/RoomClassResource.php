<?php

namespace App\Http\Resources\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\RoomClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RoomClass
 *
 * @property RoomClass $resource
 */
class RoomClassResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $roomClass = $this->resource;
        $status = $roomClass->getAttribute('status');
        $rawPrice = $roomClass->getAttribute('harga');
        $price = $rawPrice !== null ? (int) round((float) $rawPrice) : 0;

        return [
            'id' => $roomClass->id,
            'legacy_id' => $roomClass->id,
            'code' => $roomClass->code,
            'name' => $roomClass->name,
            'price' => $price,
            'formatted_price' => 'Rp'.number_format($price, 0, ',', '.'),
            'description' => $roomClass->description,
            'aplicare_code' => $roomClass->aplicare_code,
            'sirs_code' => $roomClass->sirs_code,
            'display_name' => $roomClass->code ? "{$roomClass->code} - {$roomClass->name}" : $roomClass->name,
            'status' => $status instanceof ActiveFlag ? $status->value : (string) ($status ?? ActiveFlag::Active->value),
            'is_active' => $roomClass->is_active,
            'created_at' => $roomClass->created_at,
            'updated_at' => $roomClass->updated_at,
        ];
    }
}
