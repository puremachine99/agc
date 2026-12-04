<?php

namespace Database\Factories;

use App\Models\BugReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BugReport>
 */
class BugReportFactory extends Factory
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
            'note' => fake()->sentence(),
            'screenshot_path' => 'bug-reports/'.fake()->uuid().'.png',
            'url' => 'http://localhost/dashboard',
            'page_component' => 'Dashboard',
            'user_agent' => fake()->userAgent(),
            'ip_address' => fake()->ipv4(),
            'context' => [],
            'status' => BugReport::OPEN,
        ];
    }

    public function resolved(?User $resolver = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => BugReport::RESOLVED,
            'resolved_by' => $resolver?->id ?? User::factory(),
            'resolved_at' => now(),
        ]);
    }
}
