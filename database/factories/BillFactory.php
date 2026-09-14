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
            'owner_id' => User::factory(),
            'title' => fake()->company(),
            'occurred_on' => fake()->dateTimeBetween('-1 month')->format('Y-m-d'),
            'currency' => 'USD',
            'subtotal_cents' => 0,
            'tax_cents' => 0,
            'tip_cents' => 0,
            'total_cents' => 0,
        ];
    }
}
