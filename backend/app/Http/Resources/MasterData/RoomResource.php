<?php

namespace App\Http\Resources\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Building;
use App\Models\MasterData\Floor;
use App\Models\MasterData\Room;
use App\Models\MasterData\RoomClass;
use App\Models\MasterData\Ward;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Room
 *
 * @property Room $resource
 */
class RoomResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $room = $this->resource;
        $wardRelation = $room->relationLoaded('ward') ? $room->getRelation('ward') : null;
        $ward = $wardRelation instanceof Ward ? $wardRelation : null;

        $floorRelation = $ward && $ward->relationLoaded('floor') ? $ward->getRelation('floor') : null;
        $floor = $floorRelation instanceof Floor ? $floorRelation : null;

        $buildingRelation = $floor && $floor->relationLoaded('building') ? $floor->getRelation('building') : null;
        $building = $buildingRelation instanceof Building ? $buildingRelation : null;

        $roomClassRelation = $room->relationLoaded('roomClass') ? $room->getRelation('roomClass') : null;
        $roomClass = $roomClassRelation instanceof RoomClass ? $roomClassRelation : null;

        $wardName = $ward ? (string) $ward->getAttribute('name') : null;
        $floorName = $floor ? (string) $floor->getAttribute('name') : null;
        $buildingName = $building ? (string) $building->getAttribute('name') : null;

        $wardDisplayName = null;
        if ($wardName !== null) {
            if ($floorName !== null && $buildingName !== null) {
                $wardDisplayName = "{$wardName} ({$floorName} - {$buildingName})";
            } elseif ($floorName !== null) {
                $wardDisplayName = "{$wardName} ({$floorName})";
            } else {
                $wardDisplayName = $wardName;
            }
        }

        $roomClassData = $roomClass ? [
            'id' => $roomClass->id,
            'code' => $roomClass->getAttribute('code'),
            'name' => $roomClass->getAttribute('name'),
        ] : null;

        $status = $room->getAttribute('status');

        return [
            'id' => $room->id,
            'ward_id' => $room->ward_id,
            'ward' => $this->whenLoaded('ward', fn () => $ward ? [
                'id' => $ward->id,
                'name' => $wardName,
                'floor' => $floor ? [
                    'id' => $floor->id,
                    'name' => $floorName,
                    'building' => $building ? [
                        'id' => $building->id,
                        'name' => $buildingName,
                    ] : null,
                ] : null,
            ] : null),
            'ward_display_name' => $wardDisplayName,
            'code' => $room->code,
            'name' => $room->name,
            'room_class_id' => $room->room_class_id,
            'room_class' => $this->whenLoaded('roomClass', fn () => $roomClassData),
            'class_id' => $room->room_class_id,
            'class' => $this->whenLoaded('roomClass', fn () => $roomClassData),
            'display_name' => $room->code ? "{$room->code} - {$room->name}" : $room->name,
            'description' => $room->description,
            'status' => $status instanceof ActiveFlag ? $status->value : (string) ($status ?? ActiveFlag::Active->value),
            'is_active' => $room->is_active,
            'created_at' => $room->created_at,
            'updated_at' => $room->updated_at,
        ];
    }
}
