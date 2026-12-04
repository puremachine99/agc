<?php

namespace Database\Factories;

use App\Models\CommissionPayout;
use App\Models\Sales;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommissionPayout>
 */
class CommissionPayoutFactory extends Factory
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
            'period_year' => (int) now()->year,
            'period_month' => (int) now()->month,
            'amount' => fake()->numberBetween(5, 50) * 10000,
            'commissions_count' => fake()->numberBetween(1, 10),
            'bank_name' => 'BRI',
            'bank_account_number' => fake()->numerify('##########'),
            'bank_account_name' => fake()->name(),
            'reference' => null,
            'paid_at' => now(),
        ];
    }
}
