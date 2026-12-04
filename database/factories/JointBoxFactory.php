<?php

namespace Database\Factories;

use App\Models\JointBox;
use App\Models\Odc;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JointBox>
 */
class JointBoxFactory extends Factory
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
            'code' => 'JB-'.fake()->unique()->numerify('###'),
            'name' => 'JB '.fake()->streetName(),
            'core_count' => fake()->randomElement(JointBox::CORE_COUNTS),
            'cable_color' => fake()->randomElement(array_keys(JointBox::FIBER_COLORS)),
        ];
    }
}
