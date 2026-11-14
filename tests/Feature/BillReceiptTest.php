<?php

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\PaymentRequest;
use App\Models\ReceiptUpload;
use App\Models\Recipient;
use App\Models\User;
use App\Ocr\ReceiptOcrProvider;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Storage::fake(config('filesystems.receipts_disk'));
});

/**
 * @return array<string, mixed>
 */
function scannedBillPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Osteria Nina',
        'occurred_on' => now()->toDateString(),
        'tax' => '2.00',
        'tip' => '',
        'items' => [['description' => 'Carbonara', 'quantity' => 1, 'unit_price' => '18.00']],
    ], $overrides);
}

test('a new bill keeps the scanned photo it was made from', function () {
    $user = User::factory()->create();
    $upload = ReceiptUpload::factory()->for($user)->create();

    $this->actingAs($user)
        ->post(route('bills.store'), scannedBillPayload(['receipt_upload_id' => $upload->id]))
        ->assertRedirect();

    $bill = Bill::sole();

    expect($bill->receipt_path)->toBe($upload->path)
        ->and(ReceiptUpload::count())->toBe(0);
});

test('a bill cannot claim someone else\'s scanned photo', function () {
    $user = User::factory()->create();
    $upload = ReceiptUpload::factory()->create();

    $this->actingAs($user)
        ->post(route('bills.store'), scannedBillPayload(['receipt_upload_id' => $upload->id]))
        ->assertSessionHasErrors('receipt_upload_id');

    expect(Bill::count())->toBe(0)
        ->and(ReceiptUpload::whereKey($upload->id)->exists())->toBeTrue();
});

test('a bill without a photo has no receipt link', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('bills.store'), scannedBillPayload())->assertRedirect();

    $bill = Bill::sole();

    $this->actingAs($user)
        ->get(route('bills.show', $bill))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('bill.receipt_url', null));
});

test('the owner sees the photo on the bill and edit pages', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create(['receipt_path' => 'receipts/x/photo.jpg']);
    $url = route('bills.receipt.show', $bill);

    $this->actingAs($user)
        ->get(route('bills.show', $bill))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('bill.receipt_url', $url));

    $this->actingAs($user)
        ->get(route('bills.edit', $bill))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('bill.receipt_url', $url));
});

test('the photo is streamed only to the bill\'s owner', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create(['receipt_path' => 'receipts/x/photo.jpg']);
    Storage::disk(config('filesystems.receipts_disk'))->put('receipts/x/photo.jpg', 'jpeg-bytes');

    $this->actingAs($user)
        ->get(route('bills.receipt.show', $bill))
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=3600, private')
        ->assertStreamedContent('jpeg-bytes');

    $this->actingAs(User::factory()->create())
        ->get(route('bills.receipt.show', $bill))
        ->assertNotFound();
});

test('guests cannot load a receipt photo', function () {
    $bill = Bill::factory()->create(['receipt_path' => 'receipts/x/photo.jpg']);

    $this->get(route('bills.receipt.show', $bill))->assertRedirect(route('login'));
});

test('a bill without a photo has nothing to stream', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)->get(route('bills.receipt.show', $bill))->assertNotFound();
});

test('rescanning a saved photo returns suggestions and leaves the saved items alone', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create(['receipt_path' => 'receipts/x/photo.jpg']);
    $item = BillItem::factory()->for($bill)->create(['description' => 'Typed by hand']);

    $this->actingAs($user)
        ->postJson(route('bills.receipt.rescan', $bill))
        ->assertOk()
        ->assertJsonPath('items.0.description', 'Cheeseburger')
        ->assertJsonMissingPath('receipt_upload_id');

    expect(app(ReceiptOcrProvider::class)->scannedPaths)->toBe(['receipts/x/photo.jpg'])
        ->and($bill->items()->pluck('description')->all())->toBe(['Typed by hand'])
        ->and($item->fresh())->not->toBeNull();
});

test('a locked bill cannot be rescanned', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create(['receipt_path' => 'receipts/x/photo.jpg']);
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    PaymentRequest::factory()->for($bill)->for($recipient)->for($user, 'owner')->create();

    $this->actingAs($user)
        ->postJson(route('bills.receipt.rescan', $bill))
        ->assertForbidden();

    expect(app(ReceiptOcrProvider::class)->scannedPaths)->toBe([]);
});

test('someone else\'s bill cannot be rescanned', function () {
    $bill = Bill::factory()->create(['receipt_path' => 'receipts/x/photo.jpg']);

    $this->actingAs(User::factory()->create())
        ->postJson(route('bills.receipt.rescan', $bill))
        ->assertNotFound();
});
