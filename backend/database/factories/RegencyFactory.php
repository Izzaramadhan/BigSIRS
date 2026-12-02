<?php

namespace Database\Factories;

use App\Models\Province;
use App\Models\Regency;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Regency>
 */
class RegencyFactory extends Factory
{
    protected $model = Regency::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numerify('####'),
            'name' => mb_substr('KABUPATEN '.strtoupper($this->faker->city()), 0, 255),
            'province_id' => Province::factory(),
            'is_active' => true,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
