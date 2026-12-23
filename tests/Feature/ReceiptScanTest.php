<?php

use App\Models\ReceiptUpload;
use App\Models\User;
use App\Ocr\FakeReceiptOcrProvider;
use App\Ocr\ReceiptLineItem;
use App\Ocr\ReceiptOcrProvider;
use App\Ocr\ReceiptScanResult;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Exceptions\ProviderConnectionException;

beforeEach(function () {
    Storage::fake(config('filesystems.receipts_disk'));
});

test('guests cannot scan a receipt', function () {
    $this->post(route('receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertRedirect(route('login'));
});

test('scanning a receipt returns the merchant as the bill name, its date, and candidate items, tax, and tip shaped for the bill form', function () {
    $user = User::factory()->create();

    $fake = app(ReceiptOcrProvider::class);
    expect($fake)->toBeInstanceOf(FakeReceiptOcrProvider::class);
    $fake->willReturn(new ReceiptScanResult(
        items: [
            new ReceiptLineItem(description: 'Cheeseburger', quantity: 2, unitPriceCents: 1295),
        ],
        taxCents: 233,
        tipCents: null,
        merchantName: 'Corner Diner',
        occurredOn: '2026-11-20',
    ));

    $response = $this->actingAs($user)->postJson(route('receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ]);

    $upload = ReceiptUpload::sole();

    $response->assertOk()->assertExactJson([
        'title' => 'Corner Diner',
        'occurred_on' => '2026-11-20',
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
        'receipt_upload_id' => $upload->id,
    ]);
});

test('a receipt with no merchant or date leaves the bill name and date blank', function () {
    app(ReceiptOcrProvider::class)->willReturn(new ReceiptScanResult(
        items: [new ReceiptLineItem(description: 'Coffee', quantity: 1, unitPriceCents: 350)],
        taxCents: null,
        tipCents: null,
    ));

    $this->actingAs(User::factory()->create())->postJson(route('receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertOk()
        ->assertJsonPath('title', '')
        ->assertJsonPath('occurred_on', '');
});

test('the photo is kept privately under its uploader and is what gets read', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertOk();

    $upload = ReceiptUpload::sole();

    expect($upload->user_id)->toBe($user->id)
        ->and($upload->path)->toStartWith("receipts/{$user->id}/");

    Storage::disk(config('filesystems.receipts_disk'))->assertExists($upload->path);
    expect(app(ReceiptOcrProvider::class)->scannedPaths)->toBe([$upload->path]);
});

test('a non-image upload is rejected and nothing is stored', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson(route('receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->create('receipt.pdf', 10),
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors(['receipt']);
    expect(ReceiptUpload::count())->toBe(0);
});

test('a pending photo can be read again without uploading it twice', function () {
    $user = User::factory()->create();
    $upload = ReceiptUpload::factory()->for($user)->create();

    $this->actingAs($user)
        ->postJson(route('receipt-scans.rescan', $upload))
        ->assertOk()
        ->assertJsonPath('receipt_upload_id', $upload->id)
        ->assertJsonCount(2, 'items');

    expect(app(ReceiptOcrProvider::class)->scannedPaths)->toBe([$upload->path]);
});

test('someone else\'s pending photo cannot be read again', function () {
    $upload = ReceiptUpload::factory()->create();

    $this->actingAs(User::factory()->create())
        ->postJson(route('receipt-scans.rescan', $upload))
        ->assertNotFound();

    expect(app(ReceiptOcrProvider::class)->scannedPaths)->toBe([]);
});

test('pending photos older than a day are pruned with their files', function () {
    $disk = Storage::disk(config('filesystems.receipts_disk'));

    $stale = ReceiptUpload::factory()->create(['created_at' => now()->subDays(2)]);
    $fresh = ReceiptUpload::factory()->create();
    $disk->put($stale->path, 'stale');
    $disk->put($fresh->path, 'fresh');

    $this->artisan('model:prune', ['--model' => [ReceiptUpload::class]])->assertSuccessful();

    expect(ReceiptUpload::whereKey($stale->id)->exists())->toBeFalse()
        ->and(ReceiptUpload::whereKey($fresh->id)->exists())->toBeTrue();
    $disk->assertMissing($stale->path);
    $disk->assertExists($fresh->path);
});

test('deleting an account deletes its receipt photos', function () {
    $user = User::factory()->create();
    $disk = Storage::disk(config('filesystems.receipts_disk'));
    $mine = ReceiptUpload::directoryFor($user).'/kept-with-a-bill.jpg';
    $theirs = 'receipts/someone-else/photo.jpg';
    $disk->put($mine, 'mine');
    $disk->put($theirs, 'theirs');

    $user->delete();

    $disk->assertMissing($mine);
    $disk->assertExists($theirs);
});

test('a provider connection timeout returns a recoverable validation error and keeps the photo private', function () {
    $provider = Mockery::mock(ReceiptOcrProvider::class);
    $provider->shouldReceive('scan')->once()->andThrow(
        ProviderConnectionException::forProvider('anthropic'),
    );
    $this->app->instance(ReceiptOcrProvider::class, $provider);

    $this->actingAs(User::factory()->create())->postJson(route('receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertUnprocessable()->assertJsonValidationErrors('receipt')
        ->assertJsonPath('errors.receipt.0', 'The receipt reader could not connect in time. Try again, or enter items by hand.');

    Storage::disk(config('filesystems.receipts_disk'))->assertExists(ReceiptUpload::sole()->path);
});
