<?php

namespace App\Actions;

use App\Ocr\ReceiptLineItem;
use App\Ocr\ReceiptOcrProvider;
use Illuminate\Http\UploadedFile;

class ScanReceipt
{
    public function __construct(private readonly ReceiptOcrProvider $provider)
    {
    }

    /**
     * Read candidate line items, tax, and tip off a photographed receipt,
     * shaped to drop straight into the bill form. Never authoritative — see
     * docs/decisions.md's OCR entries.
     *
     * @return array{items: array<int, array{description: string, quantity: string, unit_price: string, modifiers: array<empty>}>, tax: string, tip: string}
     */
    public function handle(UploadedFile $receipt): array
    {
        $result = $this->provider->scan($receipt->getRealPath());

        return [
            'items' => array_map(
                fn (ReceiptLineItem $item): array => [
                    'description' => $item->description,
                    'quantity' => (string) $item->quantity,
                    'unit_price' => $this->toDecimal($item->unitPriceCents),
                    'modifiers' => [],
                ],
                $result->items,
            ),
            'tax' => $result->taxCents !== null ? $this->toDecimal($result->taxCents) : '',
            'tip' => $result->tipCents !== null ? $this->toDecimal($result->tipCents) : '',
        ];
    }

    private function toDecimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
