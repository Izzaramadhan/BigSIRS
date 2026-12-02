<?php

namespace Database\Factories;

use App\Models\ActivityType;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityType>
 */
class ActivityTypeFactory extends Factory
{
    protected $model = ActivityType::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => mb_substr($this->faker->unique()->words(3, true), 0, 100),
            'parent_id' => null,
            'is_active' => $this->faker->boolean(80),
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
