<?php

namespace App\Http\Resources\Api\V1\MasterData;

use App\Models\LetterType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LetterType
 */
class LetterTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'legacy_id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'legacy_resource' => $this->legacy_resource,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
