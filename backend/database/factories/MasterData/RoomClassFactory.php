<?php

namespace Database\Factories\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\RoomClass;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomClass>
 */
class RoomClassFactory extends Factory
{
    protected $model = RoomClass::class;

    public function definition(): array
    {
        $desc = fake()->optional()->words(4, true);

        return [
            'kode' => 'KLS-'.fake()->unique()->numerify('###'),
            'nama' => mb_substr('Kelas '.fake()->unique()->words(2, true), 0, 50),
            'harga' => fake()->numberBetween(50000, 1500000),
            'deskripsi' => is_string($desc) ? mb_substr($desc, 0, 50) : null,
            'kode_aplicares' => fake()->optional()->numerify('KL#'),
            'kode_sirs' => fake()->optional()->numerify('##'),
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
