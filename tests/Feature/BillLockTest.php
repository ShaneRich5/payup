<?php

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillItemSplit;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * A bill owned by `$user` with one assigned item and a live request for it —
 * the state in which nothing that decides what anyone owes may change.
 *
 * @return array{0: Bill, 1: BillItem, 2: Recipient, 3: PaymentRequest}
 */
function lockedBill(User $user, string $requestState = 'sent'): array
{
    $bill = Bill::factory()->for($user, 'owner')->create(['subtotal_cents' => 1000, 'total_cents' => 1000]);
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($recipient);
    BillItemSplit::factory()->for($item, 'billItem')->for($recipient)->create(['amount_cents' => 1000]);

    $request = PaymentRequest::factory()->for($bill)->for($recipient)->for($user, 'owner');
    $request = match ($requestState) {
        'paid' => $request->paid(),
        'cancelled' => $request->cancelled(),
        default => $request,
    };

    return [$bill, $item, $recipient, $request->create(['amount_cents' => 1000])];
}

$billUpdate = [
    'title' => 'Corrected',
    'occurred_on' => '2026-11-01',
    'items' => [['description' => 'Pasta', 'quantity' => 1, 'unit_price' => '12.00']],
];

test('a bill with a live request cannot be updated', function () use ($billUpdate) {
    $user = User::factory()->create();
    [$bill, $item] = lockedBill($user);

    $this->actingAs($user)->patch(route('bills.update', $bill), $billUpdate)->assertForbidden();

    $this->assertModelExists($item);
    expect($bill->fresh()->title)->not->toBe('Corrected');
});

test('a paid request keeps the bill locked', function () use ($billUpdate) {
    $user = User::factory()->create();
    [$bill] = lockedBill($user, 'paid');

    $this->actingAs($user)->patch(route('bills.update', $bill), $billUpdate)->assertForbidden();
});

test('cancelling every request unlocks the bill', function () use ($billUpdate) {
    $user = User::factory()->create();
    [$bill] = lockedBill($user, 'cancelled');

    $this->actingAs($user)->patch(route('bills.update', $bill), $billUpdate)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('bills.show', $bill));

    expect($bill->fresh()->title)->toBe('Corrected');
});

test('the edit form for a locked bill sends the owner back to the bill', function () {
    $user = User::factory()->create();
    [$bill] = lockedBill($user);

    $this->actingAs($user)->get(route('bills.edit', $bill))
        ->assertRedirect(route('bills.show', $bill));
});

test('items on a locked bill cannot be reassigned', function () {
    $user = User::factory()->create();
    [$bill, $item, $recipient] = lockedBill($user);

    $this->actingAs($user)->patch(route('bills.items.splits.update', [$bill, $item]), [
        'recipient_ids' => [],
    ])->assertForbidden();

    expect($item->splits()->sole()->recipient_id)->toBe($recipient->id);
});

test('people cannot be added to or removed from a locked bill', function () {
    $user = User::factory()->create();
    [$bill, , $recipient] = lockedBill($user);

    $this->actingAs($user)->post(route('bills.recipients.store', $bill), ['name' => 'Sam'])->assertForbidden();
    $this->actingAs($user)->post(route('bills.recipients.store-self', $bill))->assertForbidden();
    $this->actingAs($user)->delete(route('bills.recipients.destroy', [$bill, $recipient]))->assertForbidden();

    expect($bill->recipients()->pluck('recipients.id')->all())->toBe([$recipient->id]);
});

test('someone else\'s locked bill is still not found rather than forbidden', function () {
    [$bill, $item] = lockedBill(User::factory()->create());

    $this->actingAs(User::factory()->create())
        ->patch(route('bills.items.splits.update', [$bill, $item]), ['recipient_ids' => []])
        ->assertNotFound();
});

test('the bill and assignment pages say when a bill is locked', function (string $state, bool $isLocked) {
    $user = User::factory()->create();
    [$bill] = lockedBill($user, $state);

    $this->actingAs($user)->get(route('bills.show', $bill))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('bill.is_locked', $isLocked));

    $this->actingAs($user)->get(route('bills.splits.index', $bill))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('bill.is_locked', $isLocked));
})->with([
    'live request' => ['sent', true],
    'only a cancelled request' => ['cancelled', false],
]);
