<?php

namespace Database\Factories;

use App\Models\Sales;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sales>
 */
class SalesFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'parent_sales_id' => null,
            'name' => fake()->name(),
            'phone' => fake()->phoneNumber(),
            'status' => 'active',
        ];
    }

    /**
     * Mark this sales as a referral reporting to a "kepala" sales.
     */
    public function referralOf(Sales $parent): static
    {
        return $this->state(fn () => ['parent_sales_id' => $parent->id]);
    }
}
