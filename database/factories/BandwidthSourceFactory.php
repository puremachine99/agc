<?php

namespace Database\Factories;

use App\Models\BandwidthSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BandwidthSource>
 */
class BandwidthSourceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'ip_prefix' => '172.20.'.fake()->unique()->numberBetween(1, 250),
            'cost_type' => BandwidthSource::TYPE_FIXED,
            'cost' => fake()->numberBetween(1, 10) * 1000000,
            'is_active' => true,
        ];
    }
}
