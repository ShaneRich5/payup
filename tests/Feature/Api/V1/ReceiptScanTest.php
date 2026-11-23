<?php

use App\Models\ReceiptUpload;
use App\Models\User;
use App\Ocr\ReceiptLineItem;
use App\Ocr\ReceiptOcrProvider;
use App\Ocr\ReceiptScanResult;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake(config('filesystems.receipts_disk'));
});

test('a scan returns candidate items, tax, and tip in cents, the merchant and date, plus the photo reference', function () {
    app(ReceiptOcrProvider::class)->willReturn(new ReceiptScanResult(
        items: [new ReceiptLineItem(description: 'Cheeseburger', quantity: 2, unitPriceCents: 1295)],
        taxCents: 233,
        tipCents: null,
        merchantName: 'Corner Diner',
        occurredOn: '2026-11-20',
    ));
    Sanctum::actingAs(User::factory()->create());

    $response = $this->postJson(route('api.v1.receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ]);

    $response->assertOk()->assertExactJson([
        'data' => [
            'receipt_upload_id' => ReceiptUpload::sole()->id,
            'items' => [
                ['description' => 'Cheeseburger', 'quantity' => 2, 'unit_price_cents' => 1295],
            ],
            'tax_cents' => 233,
            'tip_cents' => null,
            'merchant_name' => 'Corner Diner',
            'occurred_on' => '2026-11-20',
        ],
    ]);
});

test('a scan needs an image', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
    ])->assertUnprocessable()->assertJsonValidationErrors('receipt');
});

test('an uploaded photo can be read again by its uploader only', function () {
    $user = User::factory()->create();
    $upload = ReceiptUpload::factory()->for($user)->create();

    Sanctum::actingAs($user);
    $this->postJson(route('api.v1.receipt-scans.rescan', $upload))
        ->assertOk()
        ->assertJsonPath('data.receipt_upload_id', $upload->id);

    Sanctum::actingAs(User::factory()->create());
    $this->postJson(route('api.v1.receipt-scans.rescan', $upload))->assertNotFound();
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
