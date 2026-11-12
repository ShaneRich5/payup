<?php

use App\Ocr\ClaudeReceiptOcrProvider;
use App\Ocr\ReceiptLineItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

test('a valid reply is turned into line items, tax, and tip', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://api.anthropic.com/v1/messages' => Http::response([
            'content' => [[
                'type' => 'text',
                'text' => json_encode([
                    'items' => [
                        ['description' => 'Cheeseburger', 'quantity' => 2, 'unit_price_cents' => 1295],
                        ['description' => 'Fries', 'unit_price_cents' => 450],
                    ],
                    'tax_cents' => 233,
                    'tip_cents' => null,
                ]),
            ]],
        ]),
    ]);
    $receipt = UploadedFile::fake()->image('receipt.jpg');

    $result = (new ClaudeReceiptOcrProvider('test-key', 'test-model'))->scan($receipt->getRealPath());

    expect($result->items)->toEqual([
        new ReceiptLineItem(description: 'Cheeseburger', quantity: 2, unitPriceCents: 1295),
        new ReceiptLineItem(description: 'Fries', quantity: 1, unitPriceCents: 450),
    ]);
    expect($result->taxCents)->toBe(233);
    expect($result->tipCents)->toBeNull();
});

test('a reply with a line item that is not an object is rejected', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://api.anthropic.com/v1/messages' => Http::response([
            'content' => [[
                'type' => 'text',
                'text' => json_encode(['items' => ['Cheeseburger'], 'tax_cents' => null, 'tip_cents' => null]),
            ]],
        ]),
    ]);
    $receipt = UploadedFile::fake()->image('receipt.jpg');

    $scan = fn () => (new ClaudeReceiptOcrProvider('test-key', 'test-model'))->scan($receipt->getRealPath());

    expect($scan)->toThrow(RuntimeException::class, 'Claude returned an unexpected shape for the receipt scan.');
});
