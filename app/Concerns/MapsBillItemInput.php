<?php

namespace App\Concerns;

trait MapsBillItemInput
{
    /**
     * @param  array<int, array{description: string, quantity: int, unit_price: string, modifiers: array<int, array{description: string, amount: string}>}>  $items
     * @return array<int, array{description: string, quantity: int, unit_price_cents: int, total_cents: int}>
     */
    protected function billItemAttributes(array $items): array
    {
        return array_map(function (array $item): array {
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
            ];
        }, $items);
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
     * Safe as float arithmetic only because validation caps input at two decimal
     * places and within a bounded magnitude, well inside the range where
     * round() is exact.
     */
    protected function toCents(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
