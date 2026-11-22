<?php

namespace App\Ocr;

use App\Ai\Agents\ReceiptReader;
use Illuminate\Support\Str;
use Laravel\Ai\Files\Image;
use RuntimeException;

/**
 * Reads a receipt photo with a vision model through the Laravel AI SDK,
 * rather than a dedicated OCR service: asking for structured line items
 * skips a separate parsing layer on top of raw OCR text. The provider is
 * expected to change as accuracy, cost, and latency are measured against real
 * receipts (see docs/architecture.md#ocr-sits-behind-an-adapter).
 */
class AiReceiptOcrProvider implements ReceiptOcrProvider
{
    public function __construct(
        private readonly string $model,
        private readonly string $disk,
    ) {
    }

    public function scan(string $receiptPath): ReceiptScanResult
    {
        $response = (new ReceiptReader)->prompt(
            'Read the receipt in this photo.',
            attachments: [Image::fromStorage($receiptPath, $this->disk)],
            model: $this->model,
        );

        return $this->toScanResult($response->toArray());
    }

    /**
     * The schema is enforced by the provider, but a reply is still clamped to
     * sane values here, so nothing downstream sees a negative price or a zero
     * quantity.
     *
     * @param  array<string, mixed>  $structured
     */
    private function toScanResult(array $structured): ReceiptScanResult
    {
        if (! is_array($structured['items'] ?? null)) {
            throw new RuntimeException('The receipt reader returned an unexpected shape.');
        }

        $items = [];

        foreach ($structured['items'] as $item) {
            if (! is_array($item)) {
                throw new RuntimeException('The receipt reader returned an unexpected shape.');
            }

            $items[] = new ReceiptLineItem(
                description: trim((string) ($item['description'] ?? '')),
                quantity: max(1, (int) ($item['quantity'] ?? 1)),
                unitPriceCents: max(0, (int) ($item['unit_price_cents'] ?? 0)),
            );
        }

        return new ReceiptScanResult(
            items: $items,
            taxCents: isset($structured['tax_cents']) ? max(0, (int) $structured['tax_cents']) : null,
            tipCents: isset($structured['tip_cents']) ? max(0, (int) $structured['tip_cents']) : null,
            merchantName: $this->merchantName($structured['merchant_name'] ?? null),
            occurredOn: $this->purchaseDate($structured['date'] ?? null),
        );
    }

    /**
     * The name with its whitespace tidied, cut to fit a bill's title, or null
     * when nothing usable was read.
     */
    private function merchantName(mixed $name): ?string
    {
        if (! is_string($name)) {
            return null;
        }

        $name = Str::limit(Str::squish($name), 255, '');

        return $name === '' ? null : $name;
    }

    /**
     * A real calendar date in Y-m-d that isn't in the future, which is what a
     * bill accepts; anything else is treated as unread rather than guessed at.
     */
    private function purchaseDate(mixed $date): ?string
    {
        if (! is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1) {
            return null;
        }

        if (! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) || $date > today()->toDateString()) {
            return null;
        }

        return $date;
    }
}
