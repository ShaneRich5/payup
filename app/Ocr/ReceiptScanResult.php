<?php

namespace App\Ocr;

/**
 * What a provider read off a receipt: candidate line items plus whatever tax
 * and tip were printed on it, and who and when it was from. Always a
 * suggestion — see ReceiptLineItem.
 */
readonly class ReceiptScanResult
{
    /**
     * @param  array<int, ReceiptLineItem>  $items
     * @param  string|null  $merchantName  The business named on the receipt, or null if none was read.
     * @param  string|null  $occurredOn  The purchase date as Y-m-d, or null if none was read.
     */
    public function __construct(
        public array $items,
        public ?int $taxCents,
        public ?int $tipCents,
        public ?string $merchantName = null,
        public ?string $occurredOn = null,
    ) {
    }
}
