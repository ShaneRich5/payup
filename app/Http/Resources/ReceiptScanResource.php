<?php

namespace App\Http\Resources;

use App\Models\ReceiptUpload;
use App\Ocr\ReceiptLineItem;
use App\Ocr\ReceiptScanResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Candidate line items, tax, tip, merchant and date read off a receipt. The
 * merchant and date are null when unread. Suggestions only,
 * always meant to be corrected before a bill is saved. The photo itself is
 * kept as a pending upload, referenced by `receipt_upload_id`.
 *
 * @property ReceiptScanResult $resource
 */
class ReceiptScanResource extends JsonResource
{
    public function __construct(ReceiptScanResult $resource, private readonly ReceiptUpload $upload)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'receipt_upload_id' => $this->upload->id,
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
            'merchant_name' => $this->resource->merchantName,
            'occurred_on' => $this->resource->occurredOn,
        ];
    }
}
