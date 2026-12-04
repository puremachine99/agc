<?php

namespace Database\Factories;

use App\Models\Olt;
use App\Models\OltPonPort;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OltPonPort>
 */
class OltPonPortFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'olt_id' => Olt::factory(),
            'pon_number' => fake()->unique()->numberBetween(1, 16),
            'is_active' => true,
            'output_power_dbm' => fake()->randomFloat(2, 3, 10),
        ];
    }

    /** A PON the OLT has but does not use yet: no output power. */
    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
            'output_power_dbm' => null,
        ]);
    }
}
