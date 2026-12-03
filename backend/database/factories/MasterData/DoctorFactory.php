<?php

namespace Database\Factories\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Employee;
use App\Models\MasterData\Doctor;
use App\Models\MasterData\Specialization;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Doctor>
 */
class DoctorFactory extends Factory
{
    protected $model = Doctor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_mpi' => function (array $attributes): int {
                if (! empty($attributes['employee_id'])) {
                    $employee = Employee::withoutGlobalScopes()->find($attributes['employee_id']);
                    if ($employee !== null && $employee->id_mpi !== null) {
                        return (int) $employee->id_mpi;
                    }
                }

                return (int) Employee::factory()->create()->id_mpi;
            },
            'id_spesialisasi' => Specialization::factory(),
            'no_str' => $this->faker->numerify('##.##.##.##.##'),
            'sip' => $this->faker->numerify('SIP/###/####'),
            'masa_berlaku' => $this->faker->dateTimeBetween('now', '+5 years')->format('Y-m-d'),
            'kode_dpjp' => $this->faker->numerify('DPJP###'),
            'ihs_id' => $this->faker->uuid(),
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
