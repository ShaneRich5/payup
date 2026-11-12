<?php

namespace App\Ocr;

/**
 * What a provider read off a receipt: candidate line items plus whatever tax
 * and tip were printed on it. Always a suggestion — see ReceiptLineItem.
 */
readonly class ReceiptScanResult
{
    /**
     * @param  array<int, ReceiptLineItem>  $items
     */
    public function __construct(
        public array $items,
        public ?int $taxCents,
        public ?int $tipCents,
    ) {
    }
}
