<?php

namespace Database\Factories;

use App\Enums\Plan;
use App\Models\AccessGrant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccessGrant>
 */
class AccessGrantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $plan = fake()->randomElement(Plan::cases());

        return [
            'user_id' => User::factory(),
            'payment_id' => null,
            'plan' => $plan,
            'starts_at' => now(),
            'expires_at' => now()->addDays($plan->durationDays()),
        ];
    }

    /**
     * Indicate the paid period has already expired.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_at' => now()->subDays(60),
            'expires_at' => now()->subDays(30),
        ]);
    }
}
