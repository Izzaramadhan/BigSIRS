<?php

namespace Database\Factories;

use App\Models\Province;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Province>
 */
class ProvinceFactory extends Factory
{
    protected $model = Province::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => mb_substr('PROVINSI '.strtoupper($this->faker->state()), 0, 255),
            'code' => $this->faker->unique()->numerify('##'),
            'is_active' => true,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
