<?php

namespace App\Http\Resources\MasterData;

use App\Models\MasterData\FollowUpHandling;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FollowUpHandling
 */
class FollowUpHandlingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'legacy_id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'inacbg_code' => $this->inacbg_code,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
