<?php

namespace App\Http\Resources\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Building;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Building
 *
 * @property Building $resource
 */
class BuildingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $building = $this->resource;
        $status = $building->getAttribute('status');

        return [
            'id' => $building->id,
            'legacy_id' => $building->id,
            'name' => $building->name,
            'description' => $building->description,
            'status' => $status instanceof ActiveFlag ? $status->value : (string) ($status ?? ActiveFlag::Active->value),
            'is_active' => $building->is_active,
            'created_at' => $building->created_at,
            'updated_at' => $building->updated_at,
        ];
    }
}
