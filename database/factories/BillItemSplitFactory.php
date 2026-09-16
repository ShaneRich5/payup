<?php

namespace Database\Factories;

use App\Models\BillItem;
use App\Models\BillItemSplit;
use App\Models\Recipient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BillItemSplit>
 */
class BillItemSplitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bill_item_id' => BillItem::factory(),
            'recipient_id' => Recipient::factory(),
            'amount_cents' => fake()->numberBetween(100, 5000),
        ];
    }
}
