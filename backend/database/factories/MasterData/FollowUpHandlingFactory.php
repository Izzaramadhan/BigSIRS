<?php

namespace Database\Factories\MasterData;

use App\Models\MasterData\FollowUpHandling;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FollowUpHandling>
 */
class FollowUpHandlingFactory extends Factory
{
    protected $model = FollowUpHandling::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => mb_substr($this->faker->words(2, true), 0, 250),
            'code' => $this->faker->optional()->lexify('???'),
            'is_active' => true,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
