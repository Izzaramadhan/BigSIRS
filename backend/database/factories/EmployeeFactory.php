<?php

namespace Database\Factories;

use App\Enums\ActiveFlag;
use App\Models\Employee;
use App\Models\MasterData\MasterPersonIndex;
use App\Models\MasterData\Position;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_mpi' => MasterPersonIndex::factory(),
            'nip' => $this->faker->unique()->numerify('EMP-#####'),
            'id_jabatan' => fn (): int => Position::firstOrCreate(
                ['jabatan' => 'Dokter'],
                [
                    'status' => ActiveFlag::Active->value,
                    'created_at' => now()->format('Y-m-d H:i:s'),
                    'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
                ],
            )->id,
            'status' => ActiveFlag::Active->value,
        ];
    }
}
