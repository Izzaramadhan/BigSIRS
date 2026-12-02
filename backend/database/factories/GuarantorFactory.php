<?php

namespace Database\Factories;

use App\Enums\GuarantorType;
use App\Models\Guarantor;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Guarantor>
 */
class GuarantorFactory extends Factory
{
    protected $model = Guarantor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper($this->faker->unique()->bothify('ASR-####')),
            'name' => mb_substr($this->faker->company(), 0, 50),
            'type' => $this->faker->randomElement(GuarantorType::cases()),
            'is_active' => true,
            'is_government' => $this->faker->boolean(),
            'inacbg_id' => $this->faker->optional()->numerify('##'),
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
