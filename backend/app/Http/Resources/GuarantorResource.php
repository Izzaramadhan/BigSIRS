<?php

namespace App\Http\Resources;

use App\Models\Guarantor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Guarantor
 */
class GuarantorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = Guarantor::resolveGuarantorType($this->type);

        return [
            'id' => $this->id,
            'legacy_id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'type' => $type->value,
            'type_label' => $type->label(),
            'is_active' => (bool) $this->is_active,
            'is_government' => (bool) $this->is_government,
            'inacbg_id' => $this->inacbg_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
