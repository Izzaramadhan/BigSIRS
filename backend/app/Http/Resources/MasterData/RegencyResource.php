<?php

namespace App\Http\Resources\MasterData;

use App\Models\Regency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Regency
 */
class RegencyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'legacy_id' => (string) $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'province_id' => $this->province_id,
            'province_name' => $this->whenLoaded('province', fn () => $this->province?->name),
            'province' => $this->whenLoaded('province', fn () => $this->province ? [
                'id' => $this->province->id,
                'name' => $this->province->name,
            ] : null),
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
