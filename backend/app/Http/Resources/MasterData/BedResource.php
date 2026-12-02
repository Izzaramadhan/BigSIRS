<?php

namespace App\Http\Resources\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Bed;
use App\Models\MasterData\Building;
use App\Models\MasterData\Floor;
use App\Models\MasterData\Room;
use App\Models\MasterData\RoomClass;
use App\Models\MasterData\Ward;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Bed
 *
 * @property Bed $resource
 */
class BedResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $bed = $this->resource;
        $roomRelation = $bed->relationLoaded('room') ? $bed->getRelation('room') : null;
        $room = $roomRelation instanceof Room ? $roomRelation : null;

        $wardRelation = $room && $room->relationLoaded('ward') ? $room->getRelation('ward') : null;
        $ward = $wardRelation instanceof Ward ? $wardRelation : null;

        $floorRelation = $ward && $ward->relationLoaded('floor') ? $ward->getRelation('floor') : null;
        $floor = $floorRelation instanceof Floor ? $floorRelation : null;

        $buildingRelation = $floor && $floor->relationLoaded('building') ? $floor->getRelation('building') : null;
        $building = $buildingRelation instanceof Building ? $buildingRelation : null;

        $roomClassRelation = $room && $room->relationLoaded('roomClass') ? $room->getRelation('roomClass') : null;
        $roomClass = $roomClassRelation instanceof RoomClass ? $roomClassRelation : null;

        $roomName = $room ? (string) $room->getAttribute('name') : null;
        $wardName = $ward ? (string) $ward->getAttribute('name') : null;
        $floorName = $floor ? (string) $floor->getAttribute('name') : null;
        $buildingName = $building ? (string) $building->getAttribute('name') : null;
        $roomClassName = $roomClass ? (string) $roomClass->getAttribute('name') : null;

        $tableParts = array_values(array_filter(
            [$roomName, $wardName],
            static fn (?string $part): bool => $part !== null && $part !== ''
        ));
        $formParts = array_values(array_filter(
            [$roomName, $wardName, $roomClassName],
            static fn (?string $part): bool => $part !== null && $part !== ''
        ));

        $status = $bed->getAttribute('status');

        return [
            'id' => $bed->id,
            'legacy_id' => $bed->id,
            'room_id' => $bed->room_id,
            'room' => $this->whenLoaded('room', fn (): ?array => $room ? [
                'id' => $room->id,
                'code' => $room->getAttribute('code'),
                'name' => $roomName,
                'ward_id' => $room->getAttribute('ward_id'),
                'ward' => $ward ? [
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
                ] : null,
                'room_class_id' => $room->getAttribute('room_class_id'),
                'room_class' => $roomClass ? [
                    'id' => $roomClass->id,
                    'code' => $roomClass->getAttribute('code'),
                    'name' => $roomClassName,
                ] : null,
                'class' => $roomClass ? [
                    'id' => $roomClass->id,
                    'code' => $roomClass->getAttribute('code'),
                    'name' => $roomClassName,
                ] : null,
            ] : null),
            'room_table_display_name' => $tableParts !== [] ? implode(' - ', $tableParts) : null,
            'room_form_display_name' => $formParts !== [] ? implode(' - ', $formParts) : null,
            'name' => $bed->name,
            'description' => $bed->description,
            'availability' => $bed->availability,
            'is_available' => $bed->is_available,
            'status' => $status instanceof ActiveFlag ? $status->value : (string) ($status ?? ActiveFlag::Active->value),
            'is_active' => $bed->is_active,
            'created_at' => $bed->created_at,
            'updated_at' => $bed->updated_at,
        ];
    }
}
