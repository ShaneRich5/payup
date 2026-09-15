<?php

namespace Database\Factories;

use App\BillModifierCalculationType;
use App\BillModifierOperation;
use App\BillModifierStage;
use App\Models\Bill;
use App\Models\BillModifier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BillModifier>
 */
class BillModifierFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bill_id' => Bill::factory(),
            'name' => 'Delivery fee',
            'calculation_type' => BillModifierCalculationType::Fixed,
            'operation' => BillModifierOperation::Add,
            'stage_applied_to' => BillModifierStage::PostTotal,
            'value' => '8.0000',
            'amount_cents' => 800,
            'sort_order' => 0,
        ];
    }

    /**
     * A percentage taken off the item subtotal, e.g. a promo code.
     */
    public function discount(float $percentage = 10): static
    {
        return $this->state(fn (): array => [
            'name' => 'Promo discount',
            'calculation_type' => BillModifierCalculationType::Percentage,
            'operation' => BillModifierOperation::Subtract,
            'stage_applied_to' => BillModifierStage::PreTotal,
            'value' => number_format($percentage, 4, '.', ''),
            'amount_cents' => 0,
        ]);
    }

    /**
     * A percentage added after the total, e.g. large-party gratuity.
     */
    public function gratuity(float $percentage = 20): static
    {
        return $this->state(fn (): array => [
            'name' => 'Large-party gratuity',
            'calculation_type' => BillModifierCalculationType::Percentage,
            'operation' => BillModifierOperation::Add,
            'stage_applied_to' => BillModifierStage::PostTotal,
            'value' => number_format($percentage, 4, '.', ''),
            'amount_cents' => 0,
        ]);
    }
}
