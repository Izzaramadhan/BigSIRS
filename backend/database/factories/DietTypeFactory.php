<?php

namespace Database\Factories;

use App\Models\DietType;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DietType>
 */
class DietTypeFactory extends Factory
{
    protected $model = DietType::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => mb_substr($this->faker->unique()->words(3, true), 0, 50),
            'description' => $this->faker->sentence(),
            'is_active' => $this->faker->boolean(80),
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
