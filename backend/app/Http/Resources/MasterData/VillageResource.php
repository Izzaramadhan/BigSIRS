<?php

namespace App\Http\Resources\MasterData;

use App\Models\Village;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Village
 */
class VillageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'legacy_id' => $this->id,
            'district_id' => (string) $this->district_id,
            'code' => $this->code,
            'name' => $this->name,
            'district' => $this->whenLoaded('district', fn () => $this->district ? [
                'id' => (string) $this->district->id,
                'name' => $this->district->name,
                'regency_id' => (string) $this->district->regency_id,
            ] : null),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
