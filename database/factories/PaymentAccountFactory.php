<?php

namespace Database\Factories;

use App\Models\PaymentAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentAccount>
 */
class PaymentAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_type' => PaymentAccount::OWNER_ADMIN,
            'user_id' => null,
            'bank' => fake()->randomElement(['BCA', 'BRI', 'Mandiri']),
            'account_number' => (string) fake()->numerify('##########'),
            'account_name' => fake()->name(),
            'is_active' => true,
        ];
    }

    public function forCollector(\App\Models\User $user): static
    {
        return $this->state(['owner_type' => PaymentAccount::OWNER_COLLECTOR, 'user_id' => $user->id]);
    }
}
