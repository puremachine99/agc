<?php

namespace Database\Factories;

use App\Models\Odc;
use App\Models\Olt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Odc>
 */
class OdcFactory extends Factory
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
            'code' => 'ODC-'.fake()->unique()->numerify('###'),
            'name' => 'ODC '.fake()->streetName(),
            'latitude' => fake()->latitude(-7, -6),
            'longitude' => fake()->longitude(106, 107),
            'capacity_ports' => fake()->randomElement([8, 16, 24]),
            'address' => fake()->address(),
            'status' => 'active',
        ];
    }
}
