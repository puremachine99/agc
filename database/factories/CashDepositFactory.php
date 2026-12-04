<?php

namespace Database\Factories;

use App\Models\CashDeposit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashDeposit>
 */
class CashDepositFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'collector_id' => User::factory()->state(['roles' => ['collector']]),
            'method' => 'transfer',
            'amount' => fake()->numberBetween(1, 20) * 50000,
            'payments_count' => 1,
            'proof_path' => null,
            'notes' => null,
            'status' => CashDeposit::PENDING,
        ];
    }

    public function approved(?User $reviewer = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CashDeposit::APPROVED,
            'reviewed_by' => $reviewer?->id ?? User::factory(),
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(string $note = 'Bukti tidak jelas'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CashDeposit::REJECTED,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'review_note' => $note,
        ]);
    }
}
