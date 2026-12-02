<?php

namespace Database\Factories\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Building;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Building>
 */
class BuildingFactory extends Factory
{
    protected $model = Building::class;

    public function definition(): array
    {
        return [
            'nama' => mb_substr('Gedung '.fake()->unique()->words(2, true), 0, 100),
            'deskripsi' => fake()->optional()->sentence(),
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
