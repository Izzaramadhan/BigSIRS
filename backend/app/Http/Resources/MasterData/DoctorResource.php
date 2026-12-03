<?php

namespace App\Http\Resources\MasterData;

use App\Models\MasterData\Doctor;
use App\Models\MasterData\MasterPersonIndex;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Doctor
 */
class DoctorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var MasterPersonIndex|null $person */
        $person = $this->person;
        $employee = $this->employee;
        $specialization = $this->specialization;
        $position = $employee !== null && $employee->relationLoaded('position') ? $employee->position : null;

        $personData = $person !== null ? $this->formatPerson($person) : null;
        $signatureUrl = $this->resolvedSignatureUrl();

        return [
            'id' => (int) $this->id,
            'legacy_id' => (int) $this->id,
            'id_mpi' => $this->id_mpi !== null ? (int) $this->id_mpi : null,
            'employee_id' => $employee !== null ? (int) $employee->id : null,
            'specialization_id' => $this->id_spesialisasi !== null ? (int) $this->id_spesialisasi : null,
            'name' => $personData['name'] ?? '',
            'str_number' => $this->str_number,
            'sip_number' => $this->sip_number,
            'sip_valid_until' => $this->sip_valid_until,
            'bpjs_dpjp_code' => $this->bpjs_dpjp_code,
            'ihs_number' => $this->ihs_number,
            'is_active' => $this->is_active,
            'has_signature' => $signatureUrl !== null,
            'signature_url' => $signatureUrl,
            'person' => $personData,
            'employee' => $employee !== null ? [
                ...($personData ?? []),
                'id' => (int) $employee->id,
                'code' => $employee->code,
                'position_id' => $employee->id_jabatan !== null ? (int) $employee->id_jabatan : null,
                'profession' => $position?->name,
                'is_active' => $employee->is_active,
            ] : null,
            'specialization' => $specialization !== null ? [
                'id' => (int) $specialization->id,
                'code' => $specialization->code,
                'name' => $specialization->name,
                'title' => $specialization->title,
            ] : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPerson(MasterPersonIndex $person): array
    {
        $bloodType = $person->gol_darah;
        if ($bloodType === '-') {
            $bloodType = 'Unknown';
        }

        return [
            'id' => (int) $person->id,
            'name' => $person->nama ?? '',
            'national_id' => $person->no_ktp,
            'ihs_number' => $person->ihs_id ?? $this->ihs_id,
            'birth_place' => $person->tempat_lahir,
            'birth_date' => $person->tgl_lahir,
            'gender' => $person->gender,
            'nationality' => $person->kebangsaan,
            'blood_type' => $bloodType,
            'allergies' => $person->alergi_lainnya,
            'religion' => $person->agama,
            'marital_status' => $person->status_perkawinan,
            'address' => $person->alamat,
            'postal_code' => $person->kode_pos,
            'province_id' => $person->id_provinsi,
            'regency_id' => $person->id_kabupaten,
            'district_id' => $person->id_kecamatan,
            'village_id' => $person->id_kelurahan,
            'phone' => $person->no_hp !== '' ? $person->no_hp : null,
            'education_id' => $person->id_pendidikan !== null ? (int) $person->id_pendidikan : null,
            'occupation_id' => $person->id_pekerjaan !== null ? (int) $person->id_pekerjaan : null,
        ];
    }
}
