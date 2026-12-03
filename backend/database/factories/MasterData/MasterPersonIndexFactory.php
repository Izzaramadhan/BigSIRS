<?php

namespace Database\Factories\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\MasterPersonIndex;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MasterPersonIndex>
 */
class MasterPersonIndexFactory extends Factory
{
    protected $model = MasterPersonIndex::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => mb_substr($this->faker->name(), 0, 100),
            'no_hp' => '08'.$this->faker->numerify('##########'),
            'jenis_person' => 'karyawan',
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
