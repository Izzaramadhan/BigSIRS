<?php

namespace App\Http\Resources\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Building;
use App\Models\MasterData\Floor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Floor
 *
 * @property Floor $resource
 */
class FloorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $floor = $this->resource;
        $buildingRelation = $floor->relationLoaded('building') ? $floor->getRelation('building') : null;
        $building = $buildingRelation instanceof Building ? $buildingRelation : null;
        $buildingName = $building ? (string) $building->getAttribute('name') : null;
        $floorName = $floor->name;
        $status = $floor->getAttribute('status');

        return [
            'id' => $floor->id,
            'legacy_id' => $floor->id,
            'building_id' => $floor->building_id,
            'building' => $this->whenLoaded('building', fn (): ?array => $building ? [
                'id' => $building->id,
                'name' => $buildingName,
            ] : null),
            'name' => $floorName,
            'display_name' => $buildingName !== null ? "{$floorName} - {$buildingName}" : $floorName,
            'description' => $floor->description,
            'status' => $status instanceof ActiveFlag ? $status->value : (string) ($status ?? ActiveFlag::Active->value),
            'is_active' => $floor->is_active,
            'created_at' => $floor->created_at,
            'updated_at' => $floor->updated_at,
        ];
    }
}
