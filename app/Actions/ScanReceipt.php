<?php

namespace App\Actions;

use App\Ocr\ReceiptLineItem;
use App\Ocr\ReceiptOcrProvider;
use App\Ocr\ReceiptScanResult;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Exceptions\ProviderConnectionException;

class ScanReceipt
{
    public function __construct(private readonly ReceiptOcrProvider $provider)
    {
    }

    /**
     * The provider's raw reading of a stored receipt photo, in integer cents.
     * Never authoritative: see docs/decisions.md's OCR entries.
     *
     * @param  string  $receiptPath  A path on the receipts disk.
     */
    public function scan(string $receiptPath): ReceiptScanResult
    {
        try {
            return $this->provider->scan($receiptPath);
        } catch (ProviderConnectionException) {
            throw ValidationException::withMessages([
                'receipt' => 'The receipt reader could not connect in time. Try again, or enter items by hand.',
            ]);
        }
    }

    /**
     * A reading shaped to drop straight into the web bill form, which works
     * in decimal strings rather than cents. The merchant becomes the bill's
     * name and the purchase date its date; an empty string means unread.
     *
     * @return array{title: string, occurred_on: string, items: array<int, array{description: string, quantity: string, unit_price: string, modifiers: array<empty>}>, tax: string, tip: string}
     */
    public function formValues(ReceiptScanResult $result): array
    {
        return [
            'title' => $result->merchantName ?? '',
            'occurred_on' => $result->occurredOn ?? '',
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
