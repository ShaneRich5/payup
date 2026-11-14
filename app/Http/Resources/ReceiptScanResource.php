<?php

namespace App\Http\Resources;

use App\Ocr\ReceiptLineItem;
use App\Ocr\ReceiptScanResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Candidate line items, tax, and tip read off a receipt. Suggestions only —
 * never persisted, and always meant to be corrected before a bill is saved.
 *
 * @property ReceiptScanResult $resource
 */
class ReceiptScanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'items' => array_map(
                fn (ReceiptLineItem $item): array => [
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price_cents' => $item->unitPriceCents,
                ],
                $this->resource->items,
            ),
            'tax_cents' => $this->resource->taxCents,
            'tip_cents' => $this->resource->tipCents,
        ];
    }
}
