<?php

namespace Database\Factories;

use App\Models\Odc;
use App\Models\Odp;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Odp>
 */
class OdpFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'odc_id' => Odc::factory(),
            'code' => 'ODP-'.fake()->unique()->numerify('###'),
            'name' => 'ODP '.fake()->streetName(),
            'latitude' => fake()->latitude(-7, -6),
            'longitude' => fake()->longitude(106, 107),
            'capacity_ports' => fake()->randomElement([4, 8]),
            'address' => fake()->address(),
            'status' => 'active',
        ];
    }
}
