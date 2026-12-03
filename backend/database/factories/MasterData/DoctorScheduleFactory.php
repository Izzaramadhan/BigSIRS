<?php

namespace Database\Factories\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Doctor;
use App\Models\MasterData\DoctorSchedule;
use App\Models\Polyclinic;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DoctorSchedule>
 */
class DoctorScheduleFactory extends Factory
{
    protected $model = DoctorSchedule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startHour = $this->faker->numberBetween(7, 16);
        $endHour = $startHour + $this->faker->numberBetween(2, 6);
        $dayIndex = $this->faker->numberBetween(1, 7);

        return [
            'id_dokter' => Doctor::factory(),
            'id_poliklinik' => Polyclinic::factory(),
            'index_hari' => $dayIndex,
            'hari_praktik' => DoctorSchedule::dayNameFromIndex($dayIndex),
            'jam_mulai' => sprintf('%02d:00:00', $startHour),
            'jam_selesai' => sprintf('%02d:00:00', $endHour),
            'libur' => 0,
            'kuota_online' => $this->faker->numberBetween(10, 50),
            'status' => ActiveFlag::Active->value,
        ];
    }
}
