<?php

namespace Database\Factories;

use App\Models\BudgetItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BudgetItem>
 */
class BudgetItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category' => fake()->unique()->randomElement(['bandwidth', 'gaji', 'listrik', 'sewa', 'transportasi', 'lainnya']),
            'amount' => fake()->numberBetween(10, 500) * 10000,
            'direction' => BudgetItem::DIRECTION_MAX,
            'is_mandatory' => false,
            'note' => null,
        ];
    }
}
