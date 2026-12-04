<?php

namespace Database\Factories;

use App\Models\PaymentCancellationRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentCancellationRequest>
 */
class PaymentCancellationRequestFactory extends Factory
{
    /**
     * Define the model's default state. Give it a `payment_id` for anything
     * that gets approved.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_id' => null,
            'requested_by' => User::factory()->state(['roles' => ['collector']]),
            'reason' => 'Salah input bulan',
            'snapshot' => [
                'client' => fake()->name(),
                'period_month' => 11,
                'period_year' => 2026,
                'method' => 'cash',
                'amount' => 100000.0,
                'paid_at' => now()->toIso8601String(),
                'collector' => null,
                'deposit_status' => 'held',
            ],
            'status' => PaymentCancellationRequest::PENDING,
        ];
    }

    public function rejected(string $note = 'Pembayaran sudah benar'): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentCancellationRequest::REJECTED,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'review_note' => $note,
        ]);
    }
}
