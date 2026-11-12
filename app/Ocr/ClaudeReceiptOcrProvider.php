<?php

namespace App\Ocr;

use Illuminate\Support\Facades\Http;
use JsonException;
use RuntimeException;

/**
 * Reads a receipt photo with Claude's vision API rather than a dedicated OCR
 * service. A receipt is unstructured, inconsistently laid out text, and
 * asking a vision model for structured JSON line items skips writing a
 * separate parsing layer on top of raw OCR text — the provider is expected to
 * change as accuracy, cost, and latency get evaluated against real receipts
 * (see docs/architecture.md#ocr-sits-behind-an-adapter).
 */
class ClaudeReceiptOcrProvider implements ReceiptOcrProvider
{
    private const PROMPT = <<<'PROMPT'
        Read the receipt in this image and list every purchased line item,
        plus its tax and tip.

        Respond with only a JSON object, no other text, in this exact shape:
        {
          "items": [{"description": string, "quantity": integer, "unit_price_cents": integer}],
          "tax_cents": integer or null,
          "tip_cents": integer or null
        }

        Rules:
        - One items entry per distinct item on the receipt, not per unit purchased.
        - "quantity" is how many of that item were bought (default 1 if unclear).
        - "unit_price_cents" is the price of a single unit, in integer cents.
        - Do not include tax, tip, subtotal, or total as line items — report tax and tip separately in "tax_cents" and "tip_cents".
        - "tax_cents" and "tip_cents" are each null if that line isn't printed on the receipt at all — not if it's merely hard to read.
        - If you cannot confidently read a value, make your best guess rather than omitting it.
        PROMPT;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
    ) {
    }

    public function scan(string $imagePath): ReceiptScanResult
    {
        // Detected from the file's bytes, not its path extension: an
        // UploadedFile's real path is PHP's temp-upload file (e.g.
        // "phpXXXX.tmp"), which carries no extension of its own — trusting
        // one would mislabel the image and Anthropic rejects the mismatch
        // between declared and actual media type.
        $imageType = getimagesize($imagePath)[2] ?? null;
        $mediaType = $imageType !== null ? image_type_to_mime_type($imageType) : 'image/jpeg';

        $imageBytes = file_get_contents($imagePath);

        if ($imageBytes === false) {
            throw new RuntimeException("Could not read the receipt image at [{$imagePath}].");
        }

        $response = Http::withHeaders([
            'x-api-key' => $this->apiKey,
            'anthropic-version' => '2023-06-01',
        ])->post('https://api.anthropic.com/v1/messages', [
            'model' => $this->model,
            'max_tokens' => 2048,
            // A fixed-shape extraction task, not multi-step reasoning — low
            // effort cuts adaptive-thinking spend with no expected accuracy loss.
            'output_config' => ['effort' => 'low'],
            'messages' => [[
                'role' => 'user',
                'content' => [
                    [
                        'type' => 'image',
                        'source' => [
                            'type' => 'base64',
                            'media_type' => $mediaType,
                            'data' => base64_encode($imageBytes),
                        ],
                    ],
                    ['type' => 'text', 'text' => self::PROMPT],
                ],
            ]],
        ])->throw();

        $text = (string) data_get($response->json(), 'content.0.text');

        return $this->parseScanResult($text);
    }

    /**
     * Turns Claude's JSON reply into a scan result, rejecting any reply whose
     * shape doesn't match what the prompt asked for.
     */
    private function parseScanResult(string $text): ReceiptScanResult
    {
        try {
            $decoded = json_decode($text, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Claude did not return valid JSON for the receipt scan.', previous: $exception);
        }

        if (! is_array($decoded) || ! is_array($decoded['items'] ?? null)) {
            throw new RuntimeException('Claude returned an unexpected shape for the receipt scan.');
        }

        $items = [];

        foreach ($decoded['items'] as $item) {
            if (! is_array($item)) {
                throw new RuntimeException('Claude returned an unexpected shape for the receipt scan.');
            }

            $items[] = new ReceiptLineItem(
                description: (string) ($item['description'] ?? ''),
                quantity: max(1, (int) ($item['quantity'] ?? 1)),
                unitPriceCents: max(0, (int) ($item['unit_price_cents'] ?? 0)),
            );
        }

        return new ReceiptScanResult(
            items: $items,
            taxCents: isset($decoded['tax_cents']) ? max(0, (int) $decoded['tax_cents']) : null,
            tipCents: isset($decoded['tip_cents']) ? max(0, (int) $decoded['tip_cents']) : null,
        );
    }
}
