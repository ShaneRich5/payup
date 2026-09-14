<?php

namespace Database\Factories;

use App\Models\Bill;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bill>
 */
class BillFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organizer_user_id' => User::factory(),
            'merchant_name' => fake()->company(),
            'occurred_on' => fake()->dateTimeBetween('-1 month')->format('Y-m-d'),
            'currency' => 'USD',
        ];
    }
}
