<?php

namespace App\Http\Resources\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Building;
use App\Models\MasterData\Floor;
use App\Models\MasterData\Ward;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ward
 *
 * @property Ward $resource
 */
class WardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ward = $this->resource;
        $floorRelation = $ward->relationLoaded('floor') ? $ward->getRelation('floor') : null;
        $floor = $floorRelation instanceof Floor ? $floorRelation : null;

        $buildingRelation = $floor && $floor->relationLoaded('building') ? $floor->getRelation('building') : null;
        $building = $buildingRelation instanceof Building ? $buildingRelation : null;

        $floorName = $floor ? (string) $floor->getAttribute('name') : null;
        $buildingName = $building ? (string) $building->getAttribute('name') : null;

        $floorDisplayParts = array_values(array_filter(
            [$floorName, $buildingName],
            static fn (?string $part): bool => $part !== null && $part !== ''
        ));
        $floorDisplayName = $floorDisplayParts !== [] ? implode(' - ', $floorDisplayParts) : null;

        $status = $ward->getAttribute('status');

        return [
            'id' => $ward->id,
            'legacy_id' => $ward->id,
            'floor_id' => $ward->floor_id,
            'floor' => $this->whenLoaded('floor', fn (): ?array => $floor ? [
                'id' => $floor->id,
                'name' => $floorName,
                'building' => $building ? [
                    'id' => $building->id,
                    'name' => $buildingName,
                ] : null,
            ] : null),
            'floor_display_name' => $floorDisplayName,
            'code' => $ward->code,
            'name' => $ward->name,
            'display_name' => $floorDisplayName !== null ? "{$ward->name} - {$floorDisplayName}" : $ward->name,
            'description' => $ward->description,
            'status' => $status instanceof ActiveFlag ? $status->value : (string) ($status ?? ActiveFlag::Active->value),
            'is_active' => $ward->is_active,
            'created_at' => $ward->created_at,
            'updated_at' => $ward->updated_at,
        ];
    }
}
