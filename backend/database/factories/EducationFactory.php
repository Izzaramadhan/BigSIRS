<?php

namespace Database\Factories;

use App\Models\Education;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Education>
 */
class EducationFactory extends Factory
{
    protected $model = Education::class;

    public function definition(): array
    {
        return [
            'name' => mb_substr($this->faker->unique()->words(2, true), 0, 50),
            'is_active' => true,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
