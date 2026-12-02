<?php

namespace App\Http\Resources\MasterData;

use App\Models\District;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin District
 */
class DistrictResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'legacy_id' => (string) $this->id,
            'regency_id' => (string) $this->regency_id,
            'code' => $this->code,
            'name' => $this->name,
            'regency_name' => $this->whenLoaded('regency', fn () => $this->regency?->name),
            'regency' => $this->whenLoaded('regency', fn () => $this->regency ? [
                'id' => (string) $this->regency->id,
                'name' => $this->regency->name,
                'province_id' => $this->regency->province_id,
            ] : null),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
