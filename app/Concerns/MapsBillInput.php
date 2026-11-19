<?php

namespace App\Concerns;

use App\BillModifierCalculationType;
use App\BillModifierOperation;
use App\BillModifierStage;

trait MapsBillInput
{
    /**
     * `sort_order` comes from the submitted order, as for bill modifiers. Any
     * submitted item `id` is not an attribute: only UpdateBill reads it, to
     * match the item up with one already on the bill.
     *
     * @param  array<int, array{id?: string|null, description: string, quantity: int, unit_price: string, modifiers: array<int, array{description: string, amount: string}>}>  $items
     * @return array<int, array{description: string, quantity: int, unit_price_cents: int, total_cents: int, sort_order: int}>
     */
    protected function billItemAttributes(array $items): array
    {
        return array_map(function (array $item, int $index): array {
            $unitPriceCents = $this->toCents($item['unit_price']);
            $modifiersTotal = array_sum(array_map(
                fn (array $modifier): int => $this->toCents($modifier['amount']),
                $item['modifiers'],
            ));

            return [
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit_price_cents' => $unitPriceCents,
                'total_cents' => $unitPriceCents * $item['quantity'] + $modifiersTotal,
                'sort_order' => $index,
            ];
        }, $items, array_keys($items));
    }

    /**
     * @param  array<int, array{description: string, amount: string}>  $modifiers
     * @return array<int, array{description: string, amount_cents: int}>
     */
    protected function billItemModifierAttributes(array $modifiers): array
    {
        return array_map(fn (array $modifier): array => [
            'description' => $modifier['description'],
            'amount_cents' => $this->toCents($modifier['amount']),
        ], $modifiers);
    }

    /**
     * Bill-level modifiers keep their entered `value`; `amount_cents` is left at
     * zero here and resolved by `Bill::recalculateTotals()`, which is the only
     * place that knows the base a percentage applies to. `sort_order` comes
     * from the submitted order, so the form's ordering is what gets stored.
     *
     * @param  array<int, array{name: string, calculation_type: string, operation: string, stage_applied_to: string, value: string}>  $modifiers
     * @return array<int, array{name: string, calculation_type: BillModifierCalculationType, operation: BillModifierOperation, stage_applied_to: BillModifierStage, value: string, amount_cents: int, sort_order: int}>
     */
    protected function billModifierAttributes(array $modifiers): array
    {
        return array_map(fn (array $modifier, int $index): array => [
            'name' => $modifier['name'],
            'calculation_type' => BillModifierCalculationType::from($modifier['calculation_type']),
            'operation' => BillModifierOperation::from($modifier['operation']),
            'stage_applied_to' => BillModifierStage::from($modifier['stage_applied_to']),
            'value' => $modifier['value'],
            'amount_cents' => 0,
            'sort_order' => $index,
        ], $modifiers, array_keys($modifiers));
    }

    /**
     * Safe as float arithmetic only because validation caps input at two decimal
     * places and within a bounded magnitude, well inside the range where
     * round() is exact.
     */
    protected function toCents(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
