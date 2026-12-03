<?php

namespace App\Http\Resources\MasterData;

use App\Models\MasterData\Doctor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource minimal non-PII untuk dropdown `/api/v1/lookups/doctors`.
 *
 * @mixin Doctor
 */
class DoctorLookupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = $this->person;
        $specialization = $this->specialization;
        $name = $person->nama ?? '';
        $specializationName = $specialization?->name;

        return [
            'id' => (int) $this->id,
            'legacy_id' => (int) $this->id,
            'label' => $specializationName !== null && $specializationName !== ''
                ? "{$name} — {$specializationName}"
                : $name,
            'name' => $name,
            'specialization_id' => $this->id_spesialisasi !== null ? (int) $this->id_spesialisasi : null,
            'specialization_name' => $specializationName,
            'specialization' => $specialization !== null ? [
                'id' => (int) $specialization->id,
                'code' => $specialization->code,
                'name' => $specialization->name,
                'title' => $specialization->title,
            ] : null,
            'bpjs_dpjp_code' => $this->bpjs_dpjp_code,
            'is_active' => $this->is_active,
        ];
    }
}
