<?php

namespace Database\Factories;

use App\Models\Expense;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'spent_at' => fake()->dateTimeThisYear()->format('Y-m-d'),
            'category' => fake()->randomElement(['bandwidth', 'gaji', 'perangkat', 'listrik', 'transportasi', 'sewa', 'lainnya']),
            'amount' => fake()->numberBetween(10, 500) * 10000,
            'description' => fake()->optional()->sentence(),
            'receipt_link' => null,
            'created_by' => null,
        ];
    }
}
