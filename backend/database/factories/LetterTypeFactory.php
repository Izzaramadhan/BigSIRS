<?php

namespace Database\Factories;

use App\Models\LetterType;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LetterType>
 */
class LetterTypeFactory extends Factory
{
    protected $model = LetterType::class;

    public function definition(): array
    {
        return [
            'name' => mb_substr($this->faker->unique()->words(3, true), 0, 50),
            'description' => $this->faker->sentence(),
            'is_active' => true,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
