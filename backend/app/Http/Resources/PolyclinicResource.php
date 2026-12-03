<?php

namespace App\Http\Resources;

use App\Enums\ServiceType;
use App\Models\Polyclinic;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Polyclinic
 */
class PolyclinicResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $serviceType = (string) ($this->jenis ?? ServiceType::RawatJalan->value);
        $serviceTypeLabel = ServiceType::tryFrom($serviceType)?->label()
            ?? ucfirst(str_replace('-', ' ', $serviceType));

        $warehouseModel = $this->relationLoaded('legacyWarehouse')
            ? $this->legacyWarehouse
            : ($this->relationLoaded('warehouse') ? $this->warehouse : null);

        return [
            'id' => (int) $this->id,
            'legacy_id' => (int) $this->id,
            'code' => $this->code,
            'parent_id' => $this->resolvedParentId(),
            'warehouse_id' => $this->warehouse_id,
            'name' => $this->name,
            'service_type' => $serviceType,
            'service_type_label' => $serviceTypeLabel,
            'description' => $this->description,
            'bpjs_code' => $this->bpjs_code,
            'satusehat_code' => $this->satusehat_code,
            'is_visible' => (bool) $this->is_visible,
            'is_online_visible' => (bool) $this->is_online_visible,
            'quota' => (int) $this->quota,
            'jkn_quota' => (int) $this->jkn_quota,
            'ihs_id_location' => $this->ihs_id_location,
            'fhir_id_location' => $this->fhir_id_location,
            'kode_antrian' => $this->kode_antrian,
            'suara_antrian' => $this->suara_antrian,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'parent' => $this->whenLoaded('parent', fn (): ?array => $this->parent ? [
                'id' => (int) $this->parent->id,
                'code' => $this->parent->code,
                'name' => $this->parent->name,
            ] : null),
            'warehouse' => $warehouseModel !== null ? [
                'id' => (int) $warehouseModel->id,
                'code' => $warehouseModel->code ?? $warehouseModel->kode ?? null,
                'name' => $warehouseModel->name ?? $warehouseModel->nama ?? null,
            ] : null,
        ];
    }
}
