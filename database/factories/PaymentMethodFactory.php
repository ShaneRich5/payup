<?php

namespace Database\Factories;

use App\Models\PaymentMethod;
use App\Models\User;
use App\PaymentProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentMethod>
 */
class PaymentMethodFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider' => fake()->randomElement(PaymentProvider::cases()),
            'handle' => '@'.fake()->userName(),
            'label' => null,
            'position' => 0,
            'is_default' => false,
        ];
    }

    public function default(): static
    {
        return $this->state(fn (): array => ['is_default' => true]);
    }
}
