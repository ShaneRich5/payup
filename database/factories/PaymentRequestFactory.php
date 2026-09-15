<?php

namespace Database\Factories;

use App\Models\Bill;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use App\PaymentRequestStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentRequest>
 */
class PaymentRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bill_id' => Bill::factory(),
            'recipient_id' => Recipient::factory(),
            'owner_id' => User::factory(),
            'amount_cents' => fake()->numberBetween(500, 20000),
            'currency' => 'USD',
            'status' => PaymentRequestStatus::Sent,
            'sent_at' => now(),
        ];
    }

    public function viewed(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentRequestStatus::Viewed,
            'viewed_at' => now(),
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentRequestStatus::Paid,
            'paid_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentRequestStatus::Cancelled,
        ]);
    }
}
