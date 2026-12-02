<?php

namespace Database\Factories;

use App\Models\Occupation;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Occupation>
 */
class OccupationFactory extends Factory
{
    protected $model = Occupation::class;

    public function definition(): array
    {
        return [
            'name' => mb_substr($this->faker->unique()->jobTitle(), 0, 50),
            'is_active' => true,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
