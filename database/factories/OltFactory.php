<?php

namespace Database\Factories;

use App\Models\Olt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Olt>
 */
class OltFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'OLT-'.fake()->unique()->numerify('###'),
            'name' => 'OLT '.fake()->city(),
            'latitude' => fake()->latitude(-7, -6),
            'longitude' => fake()->longitude(106, 107),
            'address' => fake()->address(),
            'status' => 'active',
        ];
    }
}
