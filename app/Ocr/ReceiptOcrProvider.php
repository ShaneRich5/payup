<?php

namespace App\Ocr;

/**
 * A single adapter boundary between bill creation and whichever OCR provider
 * reads a receipt image. Swappable without touching the bill-creation flow;
 * see docs/architecture.md#ocr-sits-behind-an-adapter.
 */
interface ReceiptOcrProvider
{
    /**
     * @return array<int, ReceiptLineItem>
     */
    public function extractLineItems(string $imagePath): array;
}
