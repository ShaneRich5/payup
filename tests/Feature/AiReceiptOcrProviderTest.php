<?php

use App\Ai\Agents\ReceiptReader;
use App\Ocr\AiReceiptOcrProvider;
use App\Ocr\ReceiptLineItem;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Prompts\AgentPrompt;

beforeEach(function () {
    Storage::fake('receipts-test');
    Storage::disk('receipts-test')->put('receipts/u/photo.jpg', 'jpeg-bytes');
});

test('a structured reply is turned into line items, tax, and tip', function () {
    ReceiptReader::fake([[
        'items' => [
            ['description' => 'Cheeseburger', 'quantity' => 2, 'unit_price_cents' => 1295],
            ['description' => '  Fries ', 'quantity' => 1, 'unit_price_cents' => 450],
        ],
        'tax_cents' => 233,
        'tip_cents' => null,
    ]])->preventStrayPrompts();

    $result = (new AiReceiptOcrProvider('claude-sonnet-5', 'receipts-test'))->scan('receipts/u/photo.jpg');

    expect($result->items)->toEqual([
        new ReceiptLineItem(description: 'Cheeseburger', quantity: 2, unitPriceCents: 1295),
        new ReceiptLineItem(description: 'Fries', quantity: 1, unitPriceCents: 450),
    ])
        ->and($result->taxCents)->toBe(233)
        ->and($result->tipCents)->toBeNull();

    ReceiptReader::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->attachments->count() === 1);
});

test('out-of-range values are clamped rather than passed on', function () {
    ReceiptReader::fake([[
        'items' => [['description' => 'Refund?', 'quantity' => 0, 'unit_price_cents' => -500]],
        'tax_cents' => -10,
        'tip_cents' => 300,
    ]]);

    $result = (new AiReceiptOcrProvider('claude-sonnet-5', 'receipts-test'))->scan('receipts/u/photo.jpg');

    expect($result->items)->toEqual([
        new ReceiptLineItem(description: 'Refund?', quantity: 1, unitPriceCents: 0),
    ])
        ->and($result->taxCents)->toBe(0)
        ->and($result->tipCents)->toBe(300);
});

test('the merchant and purchase date are read off the receipt', function () {
    $purchasedOn = today()->subDays(3)->toDateString();
    ReceiptReader::fake([[
        'items' => [['description' => 'Pad Thai', 'quantity' => 1, 'unit_price_cents' => 1450]],
        'tax_cents' => null,
        'tip_cents' => null,
        'merchant_name' => "  Thai   Orchid\n",
        'date' => $purchasedOn,
    ]]);

    $result = (new AiReceiptOcrProvider('claude-sonnet-5', 'receipts-test'))->scan('receipts/u/photo.jpg');

    expect($result->merchantName)->toBe('Thai Orchid')
        ->and($result->occurredOn)->toBe($purchasedOn);
});

test('a merchant or date a bill could not use is left unread', function (mixed $merchantName, mixed $date) {
    ReceiptReader::fake([[
        'items' => [],
        'tax_cents' => null,
        'tip_cents' => null,
        'merchant_name' => $merchantName,
        'date' => $date,
    ]]);

    $result = (new AiReceiptOcrProvider('claude-sonnet-5', 'receipts-test'))->scan('receipts/u/photo.jpg');

    expect($result->merchantName)->toBeNull()
        ->and($result->occurredOn)->toBeNull();
})->with([
    'not printed' => [null, null],
    'blank name, impossible day' => ['   ', '2025-02-30'],
    'not a name, not ISO' => [42, '11/20/2025'],
]);

test('a purchase date in the future is left unread', function () {
    ReceiptReader::fake([[
        'items' => [],
        'tax_cents' => null,
        'tip_cents' => null,
        'merchant_name' => null,
        'date' => today()->addDay()->toDateString(),
    ]]);

    $result = (new AiReceiptOcrProvider('claude-sonnet-5', 'receipts-test'))->scan('receipts/u/photo.jpg');

    expect($result->occurredOn)->toBeNull();
});

test('a merchant name is cut to fit a bill name', function () {
    ReceiptReader::fake([[
        'items' => [],
        'tax_cents' => null,
        'tip_cents' => null,
        'merchant_name' => str_repeat('a', 300),
        'date' => null,
    ]]);

    $result = (new AiReceiptOcrProvider('claude-sonnet-5', 'receipts-test'))->scan('receipts/u/photo.jpg');

    expect($result->merchantName)->toHaveLength(255);
});

test('a reply without an items list is rejected', function () {
    ReceiptReader::fake([['items' => 'none', 'tax_cents' => null, 'tip_cents' => null]]);

    (new AiReceiptOcrProvider('claude-sonnet-5', 'receipts-test'))->scan('receipts/u/photo.jpg');
})->throws(RuntimeException::class);

test('the low-effort setting is only sent to Anthropic', function () {
    expect((new ReceiptReader)->providerOptions('anthropic'))->toBe(['output_config' => ['effort' => 'low']])
        ->and((new ReceiptReader)->providerOptions('openai'))->toBe([]);
});
