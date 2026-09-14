<?php

namespace Database\Factories;

use App\Models\Bill;
use App\Models\BillItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BillItem>
 */
class BillItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 3);
        $unitPrice = fake()->numberBetween(199, 4999);

        return [
            'bill_id' => Bill::factory(),
            'description' => fake()->words(2, true),
            'quantity' => $quantity,
            'unit_price_cents' => $unitPrice,
            'total_cents' => $quantity * $unitPrice,
        ];
    }
}
