<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\Plan;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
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
            'provider' => PaymentProvider::Stripe,
            'method' => PaymentMethod::Card,
            'plan' => $plan,
            'amount' => $plan->price(),
            'currency' => 'USD',
            'status' => PaymentStatus::Pending,
            'provider_ref' => 'cs_test_'.fake()->bothify('????????????????'),
        ];
    }

    /**
     * Indicate the payment was made with crypto through NOWPayments.
     */
    public function crypto(): static
    {
        return $this->state(fn (array $attributes) => [
            'provider' => PaymentProvider::NowPayments,
            'method' => PaymentMethod::Crypto,
            'provider_ref' => (string) fake()->randomNumber(9),
        ]);
    }

    /**
     * Indicate the payment is completed.
     */
    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Paid,
        ]);
    }

    /**
     * Indicate the payment failed.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Failed,
        ]);
    }

    /**
     * Indicate the payment expired before being completed.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Expired,
        ]);
    }
}
