<?php

namespace Database\Factories\MasterData;

use App\Models\MasterData\Position;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Position>
 */
class PositionFactory extends Factory
{
    protected $model = Position::class;

    public function definition(): array
    {
        return [
            'name' => mb_substr(fake()->unique()->jobTitle(), 0, 50),
            'description' => mb_substr(fake()->sentence(), 0, 50),
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'is_active' => true,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
