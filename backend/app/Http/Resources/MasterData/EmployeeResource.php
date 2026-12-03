<?php

namespace App\Http\Resources\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Employee;
use App\Models\MasterData\MasterPersonIndex;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Employee
 */
class EmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var MasterPersonIndex|null $person */
        $person = $this->person;
        $position = $this->position;

        $bloodType = $person?->gol_darah;
        if ($bloodType === '-') {
            $bloodType = 'Unknown';
        }

        return [
            'id' => (int) $this->id,
            'legacy_id' => (int) $this->id,
            'id_mpi' => $this->id_mpi !== null ? (int) $this->id_mpi : null,
            'code' => $this->code,
            'national_id' => $person?->no_ktp,
            'ihs_number' => $person?->ihs_id,
            'name' => $person->nama ?? '',
            'birth_place' => $person?->tempat_lahir,
            'birth_date' => $person?->tgl_lahir,
            'gender' => $person?->gender,
            'nationality' => $person?->kebangsaan,
            'blood_type' => $bloodType,
            'allergies' => $person?->alergi_lainnya,
            'religion' => $person?->agama,
            'marital_status' => $person?->status_perkawinan,
            'address' => $person?->alamat,
            'postal_code' => $person?->kode_pos,
            'province_id' => $person?->id_provinsi,
            'regency_id' => $person?->id_kabupaten,
            'city_id' => $person?->id_kabupaten,
            'district_id' => $person?->id_kecamatan,
            'village_id' => $person?->id_kelurahan,
            'phone' => $person !== null && $person->no_hp !== '' ? $person->no_hp : null,
            'email' => $person?->email,
            'education_id' => $person?->id_pendidikan !== null ? (int) $person->id_pendidikan : null,
            'occupation_id' => $person?->id_pekerjaan !== null ? (int) $person->id_pekerjaan : null,
            'position_id' => $this->id_jabatan !== null ? (int) $this->id_jabatan : null,
            'profession' => $position?->name,
            'position' => $position !== null ? [
                'id' => (int) $position->id,
                'name' => $position->name,
            ] : null,
            'education' => $person !== null && $person->relationLoaded('education') && $person->education !== null ? [
                'id' => (int) $person->education->id,
                'name' => $person->education->name,
            ] : null,
            'occupation' => $person !== null && $person->relationLoaded('occupation') && $person->occupation !== null ? [
                'id' => (int) $person->occupation->id,
                'name' => $person->occupation->name,
            ] : null,
            'is_active' => $this->status === ActiveFlag::Active,
            'signature_path' => $this->signature_path,
            'signature_url' => $this->signature_url,
            'has_signature' => $this->has_signature,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
