<?php

namespace App\Ocr;

/**
 * One line item a provider read off a receipt. Always a suggestion — never
 * written straight to a BillItem, only used to pre-fill the editable bill form.
 */
readonly class ReceiptLineItem
{
    public function __construct(
        public string $description,
        public int $quantity,
        public int $unitPriceCents,
    ) {
    }
}
