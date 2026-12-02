<?php

namespace Database\Factories;

use App\Models\District;
use App\Models\Regency;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<District>
 */
class DistrictFactory extends Factory
{
    protected $model = District::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numerify('#######'),
            'name' => mb_substr('KECAMATAN '.strtoupper($this->faker->city()), 0, 255),
            'regency_id' => Regency::factory(),
            'is_active' => true,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
