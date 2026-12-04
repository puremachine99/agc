<?php

namespace Database\Factories;

use App\Models\DamageItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DamageItem>
 */
class DamageItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Ganti adaptor', 'Ganti konektor SC', 'Sambung kabel putus', 'Ganti modem', 'Ganti patch cord']),
            'cost' => fake()->numberBetween(1, 20) * 10000,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
