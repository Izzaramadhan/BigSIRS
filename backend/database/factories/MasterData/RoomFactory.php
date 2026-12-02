<?php

namespace Database\Factories\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\Room;
use App\Models\MasterData\RoomClass;
use App\Models\MasterData\Ward;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    protected $model = Room::class;

    public function definition(): array
    {
        return [
            'id_bangsal' => Ward::factory(),
            'id_kelas' => RoomClass::factory(),
            'kode' => 'KMR-'.fake()->unique()->numerify('####'),
            'nama' => 'Kamar '.fake()->unique()->numerify('###'),
            'deskripsi' => fake()->optional()->sentence(),
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
            'status_update_aplicares' => 0,
            'status_update_sirs' => 0,
        ];
    }
}
