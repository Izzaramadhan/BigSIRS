<?php

namespace Database\Factories;

use App\Models\District;
use App\Models\Village;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Village>
 */
class VillageFactory extends Factory
{
    protected $model = Village::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'district_id' => District::factory(),
            'code' => $this->faker->unique()->numerify('110101####'),
            'name' => mb_substr(strtoupper($this->faker->citySuffix.' '.$this->faker->streetName), 0, 255),
            'is_active' => true,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
