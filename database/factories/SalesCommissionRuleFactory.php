<?php

namespace Database\Factories;

use App\Models\Sales;
use App\Models\SalesCommissionRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesCommissionRule>
 */
class SalesCommissionRuleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sales_id' => Sales::factory(),
            'type' => 'self',
            'first_join_amount' => fake()->numberBetween(20, 50) * 1000,
            'monthly_amount' => fake()->numberBetween(5, 20) * 1000,
        ];
    }

    public function referral(): static
    {
        return $this->state(fn () => ['type' => 'referral']);
    }
}
