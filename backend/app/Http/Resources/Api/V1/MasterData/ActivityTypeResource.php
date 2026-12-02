<?php

namespace App\Http\Resources\Api\V1\MasterData;

use App\Models\ActivityType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ActivityType
 */
class ActivityTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'legacy_id' => $this->id,
            'parent_id' => $this->parent_id !== null ? (int) $this->parent_id : null,
            'parent' => $this->whenLoaded('parent', fn () => $this->parent ? [
                'id' => $this->parent->id,
                'name' => $this->parent->name,
            ] : null),
            'name' => $this->name,
            'type' => $this->type,
            'is_active' => (bool) $this->is_active,
            'children' => ActivityTypeResource::collection($this->whenLoaded('children')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
