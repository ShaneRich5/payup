<?php

namespace Database\Factories;

use App\Models\BillItem;
use App\Models\BillItemModifier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BillItemModifier>
 */
class BillItemModifierFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bill_item_id' => BillItem::factory(),
            'description' => fake()->randomElement(['Extra cheese', 'No onions', 'Large size']),
            'amount_cents' => fake()->numberBetween(100, 500),
        ];
    }

    /**
     * A modifier that reduces the item's total, e.g. an item-specific discount.
     */
    public function discount(): static
    {
        return $this->state(fn (): array => [
            'description' => 'Discount',
            'amount_cents' => -1 * fake()->numberBetween(100, 500),
        ]);
    }
}
