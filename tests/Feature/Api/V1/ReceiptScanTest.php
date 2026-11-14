<?php

use App\Models\User;
use App\Ocr\ReceiptLineItem;
use App\Ocr\ReceiptOcrProvider;
use App\Ocr\ReceiptScanResult;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

test('a scan returns candidate items, tax, and tip in cents', function () {
    app(ReceiptOcrProvider::class)->willReturn(new ReceiptScanResult(
        items: [new ReceiptLineItem(description: 'Cheeseburger', quantity: 2, unitPriceCents: 1295)],
        taxCents: 233,
        tipCents: null,
    ));
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertOk()->assertExactJson([
        'data' => [
            'items' => [
                ['description' => 'Cheeseburger', 'quantity' => 2, 'unit_price_cents' => 1295],
            ],
            'tax_cents' => 233,
            'tip_cents' => null,
        ],
    ]);
});

test('a scan needs an image', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
    ])->assertUnprocessable()->assertJsonValidationErrors('receipt');
});

test('scans are throttled per user', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    foreach (range(1, 10) as $attempt) {
        $this->postJson(route('api.v1.receipt-scans.store'), [
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertOk();
    }

    $this->postJson(route('api.v1.receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertTooManyRequests();

    RateLimiter::clear('receipt-scans');
});
