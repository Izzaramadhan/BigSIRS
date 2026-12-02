<?php

namespace Database\Factories\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Floor;
use App\Models\MasterData\Ward;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ward>
 */
class WardFactory extends Factory
{
    protected $model = Ward::class;

    public function definition(): array
    {
        return [
            'id_lantai' => Floor::factory(),
            'kode' => 'BGS-'.fake()->unique()->numerify('####'),
            'nama' => mb_substr('Bangsal '.fake()->unique()->words(2, true), 0, 100),
            'deskripsi' => fake()->optional()->sentence(),
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
