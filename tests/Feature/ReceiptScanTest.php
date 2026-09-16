<?php

use App\Models\User;
use App\Ocr\FakeReceiptOcrProvider;
use App\Ocr\ReceiptLineItem;
use App\Ocr\ReceiptOcrProvider;
use App\Ocr\ReceiptScanResult;
use Illuminate\Http\UploadedFile;

test('guests cannot scan a receipt', function () {
    $this->post(route('receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertRedirect(route('login'));
});

test('scanning a receipt returns candidate items, tax, and tip shaped for the bill form', function () {
    $user = User::factory()->create();

    $fake = app(ReceiptOcrProvider::class);
    expect($fake)->toBeInstanceOf(FakeReceiptOcrProvider::class);
    $fake->willReturn(new ReceiptScanResult(
        items: [
            new ReceiptLineItem(description: 'Cheeseburger', quantity: 2, unitPriceCents: 1295),
        ],
        taxCents: 233,
        tipCents: null,
    ));

    $response = $this->actingAs($user)->postJson(route('receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ]);

    $response->assertOk()->assertExactJson([
        'items' => [
            [
                'description' => 'Cheeseburger',
                'quantity' => '2',
                'unit_price' => '12.95',
                'modifiers' => [],
            ],
        ],
        'tax' => '2.33',
        'tip' => '',
    ]);
});

test('a non-image upload is rejected', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson(route('receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->create('receipt.pdf', 10),
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors(['receipt']);
});
