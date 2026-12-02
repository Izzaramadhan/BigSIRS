<?php

namespace App\Http\Requests\MasterData;

use App\Models\Legacy\LegacyDoctor;
use App\Models\Legacy\LegacyEmployee;
use App\Models\MasterData\Doctor;
use App\Support\LegacyAccess;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $authModel = LegacyAccess::isAvailable('ref_dokter') ? LegacyDoctor::class : Doctor::class;

        return $user->can('create', $authModel);
    }

    public function rules(): array
    {
        $isLegacy = LegacyAccess::isAvailable('ref_dokter');
        $employeeTable = $isLegacy ? 'legacy.ref_pegawai' : 'employees';
        $specializationTable = $isLegacy ? 'legacy.ref_spesialisasi' : 'specializations';

        $employeeRules = ['nullable', 'integer', "exists:{$employeeTable},id"];
        if ($isLegacy) {
            $employeeRules[] = function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }
                $employee = LegacyEmployee::find($value);
                if ($employee && $employee->id_mpi && LegacyDoctor::where('id_mpi', $employee->id_mpi)->exists()) {
                    $fail('Pegawai ini sudah terdaftar sebagai dokter.');
                }
            };
        } else {
            $employeeRules[] = Rule::unique('doctors', 'employee_id')->whereNull('deleted_at');
        }

        return [
            // If employee_id is null, it means creating a new Employee
            'employee_id' => $employeeRules,

            // Person/Employee fields
            'person' => ['required', 'array'],
            'person.national_id' => [
                'nullable',
                'string',
                'max:20',
            ],
            'person.ihs_number' => ['nullable', 'string', 'max:255'],
            'person.name' => ['required', 'string', 'max:255'],
            'person.birth_place' => ['nullable', 'string', 'max:255'],
            'person.birth_date' => ['nullable', 'date'],
            'person.gender' => ['required', 'in:L,P'],
            'person.nationality' => ['nullable', 'in:WNI,WNA'],
            'person.blood_type' => ['nullable', 'in:A,B,AB,O,Unknown'],
            'person.allergies' => ['nullable', 'string'],
            'person.religion' => ['nullable', 'string', 'max:50'],
            'person.marital_status' => ['nullable', 'string', 'max:50'],
            'person.address' => ['nullable', 'string'],
            'person.postal_code' => ['nullable', 'string', 'max:10'],
            'person.province_id' => ['nullable', 'string', 'max:10'],
            'person.regency_id' => ['nullable', 'string', 'max:10'],
            'person.district_id' => ['nullable', 'string', 'max:10'],
            'person.village_id' => ['nullable', 'string', 'max:15'],
            'person.phone' => ['nullable', 'string', 'max:20'],
            'person.education_id' => ['nullable', 'integer'],
            'person.occupation_id' => ['nullable', 'integer'],

            // Professional/Doctor Profile fields
            'professional' => ['required', 'array'],
            'professional.specialization_id' => ['required', 'integer', "exists:{$specializationTable},id"],
            'professional.str_number' => ['nullable', 'string', 'max:50'],
            'professional.sip_number' => [
                'nullable',
                'string',
                'max:255',
            ],
            'professional.sip_valid_until' => ['nullable', 'date'],
            'professional.bpjs_dpjp_code' => ['nullable', 'string', 'max:50'],
            'professional.is_active' => ['boolean'],

            // Signature file
            'signature' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:2048'],
        ];
    }
}
