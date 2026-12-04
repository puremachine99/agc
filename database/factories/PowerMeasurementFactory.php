<?php

namespace Database\Factories;

use App\Models\Odp;
use App\Models\PowerMeasurement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PowerMeasurement>
 */
class PowerMeasurementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'measurable_type' => 'odp',
            'measurable_id' => Odp::factory(),
            'power_dbm' => fake()->randomFloat(2, -28, -15),
            'wavelength_nm' => 1490,
            'measured_at' => now(),
            'measured_by' => null,
            'notes' => null,
        ];
    }
}
