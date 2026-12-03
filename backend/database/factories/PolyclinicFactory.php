<?php

namespace Database\Factories;

use App\Enums\ActiveFlag;
use App\Enums\ServiceType;
use App\Models\Polyclinic;
use App\Support\DeletedMarker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Polyclinic>
 */
class PolyclinicFactory extends Factory
{
    protected $model = Polyclinic::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode' => strtoupper($this->faker->unique()->bothify('POLI-####')),
            'nama' => mb_substr($this->faker->words(3, true), 0, 50),
            'jenis' => $this->faker->randomElement(ServiceType::cases())->value,
            'deskripsi' => $this->faker->optional()->sentence(),
            'tampil' => ActiveFlag::Active->value,
            'tampil_online' => ActiveFlag::Inactive->value,
            'status_gudang' => ActiveFlag::Inactive->value,
            'kuota' => $this->faker->numberBetween(0, 50),
            'kuota_jkn' => $this->faker->numberBetween(0, 30),
            'kode_bpjs' => $this->faker->optional()->numerify('BPJS-####'),
            'fhir_resource_id' => $this->faker->optional()->uuid(),
            'status' => ActiveFlag::Active->value,
            'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
        ];
    }
}
