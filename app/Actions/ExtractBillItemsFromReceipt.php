<?php

namespace App\Actions;

use App\Ocr\ReceiptLineItem;
use App\Ocr\ReceiptOcrProvider;
use Illuminate\Http\UploadedFile;

class ExtractBillItemsFromReceipt
{
    public function __construct(private readonly ReceiptOcrProvider $provider) {}

    /**
     * Read candidate line items off a photographed receipt, shaped to drop
     * straight into the bill form's editable item list. Never authoritative —
     * see docs/decisions.md's OCR entries.
     *
     * @return array<int, array{description: string, quantity: string, unit_price: string, modifiers: array<empty>}>
     */
    public function handle(UploadedFile $receipt): array
    {
        return array_map(
            fn (ReceiptLineItem $item): array => [
                'description' => $item->description,
                'quantity' => (string) $item->quantity,
                'unit_price' => number_format($item->unitPriceCents / 100, 2, '.', ''),
                'modifiers' => [],
            ],
            $this->provider->extractLineItems($receipt->getRealPath()),
        );
    }
}
