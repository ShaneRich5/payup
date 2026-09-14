<?php

namespace App\Concerns;

trait MapsLineItemInput
{
    /**
     * @param  array<int, array{name: string, quantity: int, unit_price: string}>  $lineItems
     * @return array<int, array{name: string, quantity: int, unit_price_cents: int}>
     */
    protected function lineItemAttributes(array $lineItems): array
    {
        return array_map(
            fn (array $lineItem): array => [
                'name' => $lineItem['name'],
                'quantity' => $lineItem['quantity'],
                'unit_price_cents' => $this->toCents($lineItem['unit_price']),
            ],
            $lineItems,
        );
    }

    /**
     * Safe as float arithmetic only because validation caps input at two decimal
     * places and 99999.99, well inside the range where round() is exact.
     */
    private function toCents(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
