<?php

namespace App\Ocr;

/**
 * Bound instead of a real provider outside production so the suite never
 * makes a network call or pays per request. Tests that care about specific
 * output should bind their own instance via `willReturn()`.
 */
class FakeReceiptOcrProvider implements ReceiptOcrProvider
{
    private ReceiptScanResult $result;

    public function __construct()
    {
        $this->result = new ReceiptScanResult(
            items: [
                new ReceiptLineItem(description: 'Cheeseburger', quantity: 1, unitPriceCents: 1295),
                new ReceiptLineItem(description: 'Fries', quantity: 1, unitPriceCents: 495),
            ],
            taxCents: 144,
            tipCents: null,
        );
    }

    public function willReturn(ReceiptScanResult $result): void
    {
        $this->result = $result;
    }

    public function scan(string $imagePath): ReceiptScanResult
    {
        return $this->result;
    }
}
