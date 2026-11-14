<?php

namespace Database\Factories;

use App\Models\Recipient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Recipient>
 */
class RecipientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'name' => fake()->unique()->firstName(),
            'email' => null,
            'phone' => null,
        ];
    }

    /**
     * The owner's own entry in their address book.
     */
    public function self(): static
    {
        return $this->state(fn (): array => [
            'is_self' => true,
        ]);
    }

    /**
     * A recipient who can actually be sent a payment request.
     */
    public function reachable(): static
    {
        return $this->state(fn (): array => [
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+1'.fake()->numerify('##########'),
        ]);
    }
}
