<?php

namespace App\Concerns;

trait MapsBillItemInput
{
    /**
     * @param  array<int, array{description: string, quantity: int, unit_price: string}>  $items
     * @return array<int, array{description: string, quantity: int, unit_price_cents: int, total_cents: int}>
     */
    protected function billItemAttributes(array $items): array
    {
        return array_map(function (array $item): array {
            $unitPriceCents = $this->toCents($item['unit_price']);

            return [
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit_price_cents' => $unitPriceCents,
                'total_cents' => $unitPriceCents * $item['quantity'],
            ];
        }, $items);
    }

    /**
     * Safe as float arithmetic only because validation caps input at two decimal
     * places and 99999.99, well inside the range where round() is exact.
     */
    protected function toCents(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
