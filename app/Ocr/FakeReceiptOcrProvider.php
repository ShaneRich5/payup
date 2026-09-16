<?php

namespace App\Ocr;

/**
 * Bound instead of a real provider outside production so the suite never
 * makes a network call or pays per request. Tests that care about specific
 * output should bind their own instance via `willReturn()`.
 */
class FakeReceiptOcrProvider implements ReceiptOcrProvider
{
    /**
     * @var array<int, ReceiptLineItem>
     */
    private array $lineItems;

    public function __construct()
    {
        $this->lineItems = [
            new ReceiptLineItem(description: 'Cheeseburger', quantity: 1, unitPriceCents: 1295),
            new ReceiptLineItem(description: 'Fries', quantity: 1, unitPriceCents: 495),
        ];
    }

    /**
     * @param  array<int, ReceiptLineItem>  $lineItems
     */
    public function willReturn(array $lineItems): void
    {
        $this->lineItems = $lineItems;
    }

    public function extractLineItems(string $imagePath): array
    {
        return $this->lineItems;
    }
}
