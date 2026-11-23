<?php

use App\Actions\AllocateBillTotal;
use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillModifier;
use App\Models\PaymentMethod;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use App\PaymentProvider;
use App\PaymentRequestStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;

/**
 * Put one item worth `$totalCents` on the bill and split it evenly between the
 * given recipients, the way the assignment page would.
 *
 * @param  Collection<int, Recipient>  $recipients
 */
function assignEvenly(Bill $bill, Collection $recipients, int $totalCents): BillItem
{
    $item = BillItem::factory()->for($bill)->create(['total_cents' => $totalCents]);

    $shares = app(AllocateBillTotal::class)->allocate(
        $totalCents,
        array_fill_keys($recipients->pluck('id')->all(), 1),
    );

    foreach ($shares as $recipientId => $amountCents) {
        $item->splits()->create([
            'recipient_id' => $recipientId,
            'amount_cents' => $amountCents,
        ]);
    }

    return $item;
}

test('guests cannot send payment requests', function () {
    $bill = Bill::factory()->create();

    $this->post(route('bills.payment-requests.store', $bill))
        ->assertRedirect(route('login'));

    $this->assertDatabaseCount('payment_requests', 0);
});

test('sending requests creates one per recipient for what they were assigned', function () {
    $user = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->for($user, 'owner')->create([
        'subtotal_cents' => 3000,
        'total_cents' => 4000,
    ]);
    $recipients = Recipient::factory()->for($user, 'owner')->count(3)->create();
    $bill->recipients()->attach($recipients);
    assignEvenly($bill, $recipients, 3000);

    $response = $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));

    $response->assertSessionHasNoErrors()->assertRedirect();

    $this->assertDatabaseCount('payment_requests', 3);

    $amounts = PaymentRequest::pluck('amount_cents');
    expect($amounts->sum())->toBe(4000);
    expect($amounts->values()->all())->toEqualCanonicalizing([1334, 1333, 1333]);

    $first = PaymentRequest::first();
    expect($first->owner_id)->toBe($user->id);
    expect($first->currency)->toBe('USD');
    expect($first->status)->toBe(PaymentRequestStatus::Sent);
    expect($first->sent_at)->not->toBeNull();
    expect($first->token)->toHaveLength(40);
});

test('sending requests again skips recipients who already have one', function () {
    $user = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $recipients = Recipient::factory()->for($user, 'owner')->count(2)->create();
    $bill->recipients()->attach($recipients);
    assignEvenly($bill, $recipients, 2000);

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));
    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));

    $this->assertDatabaseCount('payment_requests', 2);
});

test('a new recipient added later gets a request without disturbing existing ones', function () {
    $user = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $first = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($first);
    assignEvenly($bill, collect([$first]), 1000);

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));
    $existingToken = PaymentRequest::sole()->token;

    $second = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($second);
    assignEvenly($bill, collect([$second]), 1000);
    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));

    $this->assertDatabaseCount('payment_requests', 2);
    expect(PaymentRequest::where('recipient_id', $first->id)->sole()->token)->toBe($existingToken);
});

test('each recipient is asked for their own items plus a proportional share of the rest', function () {
    $user = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->for($user, 'owner')->create([
        'subtotal_cents' => 3000,
        'total_cents' => 3600,
    ]);
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $bill->recipients()->attach([$alex->id, $jordan->id]);

    $expensive = BillItem::factory()->for($bill)->create(['total_cents' => 2000]);
    $expensive->splits()->create(['recipient_id' => $alex->id, 'amount_cents' => 2000]);

    $cheap = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    $cheap->splits()->create(['recipient_id' => $jordan->id, 'amount_cents' => 1000]);

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill))
        ->assertSessionHasNoErrors();

    // The $600 pool splits 2:1, following what each of them ordered.
    expect(PaymentRequest::where('recipient_id', $alex->id)->sole()->amount_cents)->toBe(2400);
    expect(PaymentRequest::where('recipient_id', $jordan->id)->sole()->amount_cents)->toBe(1200);
});

test('a recipient with nothing assigned is skipped rather than asked for nothing', function () {
    $user = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->for($user, 'owner')->create([
        'subtotal_cents' => 1000,
        'total_cents' => 1000,
    ]);
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $bill->recipients()->attach([$alex->id, $jordan->id]);
    assignEvenly($bill, collect([$alex]), 1000);

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill))
        ->assertSessionHasNoErrors();

    expect(PaymentRequest::sole()->recipient_id)->toBe($alex->id);
});

test('unassigned items are not billed to anyone', function () {
    $user = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->for($user, 'owner')->create([
        'subtotal_cents' => 3000,
        'total_cents' => 3000,
    ]);
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($recipient);

    assignEvenly($bill, collect([$recipient]), 1000);
    BillItem::factory()->for($bill)->create(['total_cents' => 2000]);

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));

    // Their own item only — the owner covers the $20.00 nobody claimed.
    expect(PaymentRequest::sole()->amount_cents)->toBe(1000);
});

test('a bill with no recipients sends nothing', function () {
    $user = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('payment_requests', 0);
});

test('payment requests cannot be sent for a bill owned by someone else', function () {
    $user = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->create();
    $recipient = Recipient::factory()->create();
    $bill->recipients()->attach($recipient);

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill))
        ->assertNotFound();

    $this->assertDatabaseCount('payment_requests', 0);
});

test('a cancelled request is reissued for the same amount on the next send', function () {
    $user = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->for($user, 'owner')->create([
        'subtotal_cents' => 3000,
        'total_cents' => 3600,
    ]);
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $bill->recipients()->attach([$alex->id, $jordan->id]);
    BillItem::factory()->for($bill)->create(['total_cents' => 2000])
        ->splits()->create(['recipient_id' => $alex->id, 'amount_cents' => 2000]);
    BillItem::factory()->for($bill)->create(['total_cents' => 1000])
        ->splits()->create(['recipient_id' => $jordan->id, 'amount_cents' => 1000]);

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));
    $cancelled = PaymentRequest::where('recipient_id', $jordan->id)->sole();
    $this->actingAs($user)->post(route('payment-requests.cancel', $cancelled));

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill))
        ->assertSessionHasNoErrors();

    // Jordan's share of the $6.00 pool, not the whole pool a second time.
    $reissued = PaymentRequest::where('recipient_id', $jordan->id)->where('status', '!=', 'cancelled')->sole();
    expect($reissued->amount_cents)->toBe(1200);
    expect($reissued->token)->not->toBe($cancelled->token);
    expect($cancelled->refresh()->status)->toBe(PaymentRequestStatus::Cancelled);

    expect($bill->activePaymentRequests()->sum('amount_cents'))->toBe(3600);
});

test('the owner\'s own share counts towards the split but is never requested', function () {
    $user = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->for($user, 'owner')->create([
        'subtotal_cents' => 3000,
        'total_cents' => 3600,
    ]);
    $me = Recipient::factory()->for($user, 'owner')->self()->create();
    $alex = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach([$me->id, $alex->id]);
    BillItem::factory()->for($bill)->create(['total_cents' => 2000])
        ->splits()->create(['recipient_id' => $me->id, 'amount_cents' => 2000]);
    BillItem::factory()->for($bill)->create(['total_cents' => 1000])
        ->splits()->create(['recipient_id' => $alex->id, 'amount_cents' => 1000]);

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));

    // Alex is asked for a third of the tax and tip, not all of it.
    expect(PaymentRequest::sole()->recipient_id)->toBe($alex->id);
    expect(PaymentRequest::sole()->amount_cents)->toBe(1200);

    $this->actingAs($user)->get(route('bills.show', $bill))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('bill.recipients.0.is_self', true)
            ->where('bill.recipients.0.share_cents', 2400)
            ->where('bill.can_send_requests', false));
});

test('only one live request may exist per person per bill', function () {
    $bill = Bill::factory()->create();
    $recipient = Recipient::factory()->create();
    PaymentRequest::factory()->for($bill)->for($recipient)->cancelled()->create();
    PaymentRequest::factory()->for($bill)->for($recipient)->create();

    expect(fn () => PaymentRequest::factory()->for($bill)->for($recipient)->create())
        ->toThrow(UniqueConstraintViolationException::class);
});

test('a request is marked paid, optionally with how', function () {
    $user = User::factory()->create();
    $paymentRequest = PaymentRequest::factory()->for($user, 'owner')->create();

    $response = $this->actingAs($user)->post(
        route('payment-requests.mark-paid', $paymentRequest),
        ['payment_method' => 'venmo'],
    );

    $response->assertSessionHasNoErrors()->assertRedirect();

    $paymentRequest->refresh();

    expect($paymentRequest->status)->toBe(PaymentRequestStatus::Paid);
    expect($paymentRequest->paid_at)->not->toBeNull();
    expect($paymentRequest->payment_method)->toBe(PaymentProvider::Venmo);
});

test('a request can be marked paid without saying how', function () {
    $user = User::factory()->create();
    $paymentRequest = PaymentRequest::factory()->for($user, 'owner')->create();

    $this->actingAs($user)->post(route('payment-requests.mark-paid', $paymentRequest))
        ->assertSessionHasNoErrors();

    expect($paymentRequest->refresh()->payment_method)->toBeNull();
});

test('another user cannot mark someone else\'s request paid', function () {
    $user = User::factory()->create();
    $paymentRequest = PaymentRequest::factory()->create();

    $this->actingAs($user)->post(route('payment-requests.mark-paid', $paymentRequest))
        ->assertNotFound();

    expect($paymentRequest->refresh()->status)->toBe(PaymentRequestStatus::Sent);
});

test('a request is cancelled, not deleted', function () {
    $user = User::factory()->create();
    $paymentRequest = PaymentRequest::factory()->for($user, 'owner')->create();

    $response = $this->actingAs($user)->post(route('payment-requests.cancel', $paymentRequest));

    $response->assertSessionHasNoErrors()->assertRedirect();

    $paymentRequest->refresh();
    expect($paymentRequest->status)->toBe(PaymentRequestStatus::Cancelled);
    $this->assertModelExists($paymentRequest);
});

test('another user cannot cancel someone else\'s request', function () {
    $user = User::factory()->create();
    $paymentRequest = PaymentRequest::factory()->create();

    $this->actingAs($user)->post(route('payment-requests.cancel', $paymentRequest))
        ->assertNotFound();

    expect($paymentRequest->refresh()->status)->toBe(PaymentRequestStatus::Sent);
});

test('the public page is viewable without authentication', function () {
    $owner = User::factory()->create(['name' => 'Shane']);
    PaymentMethod::factory()->for($owner)->default()->create(['handle' => '@shane']);
    $bill = Bill::factory()->for($owner, 'owner')->create(['title' => 'Tartine Bakery']);
    $paymentRequest = PaymentRequest::factory()->for($bill)->for($owner, 'owner')->create(['amount_cents' => 2450]);

    $response = $this->get(route('payment-requests.show', $paymentRequest->token));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('payment-requests/show')
            ->where('billTitle', 'Tartine Bakery')
            ->where('ownerName', 'Shane')
            ->where('amountCents', 2450)
            ->where('status', 'viewed')
            ->has('paymentMethods', 1)
    );
});

test('the public page breaks the amount down into the payer\'s own items and extras', function () {
    $owner = User::factory()->create();
    $bill = Bill::factory()->for($owner, 'owner')->create(['tax_cents' => 300]);
    $alex = Recipient::factory()->create(['owner_id' => $owner->id, 'name' => 'Alexandra']);
    $other = Recipient::factory()->create(['owner_id' => $owner->id, 'name' => 'Samwise']);
    $bill->recipients()->attach([$alex->id, $other->id]);

    $carbonara = BillItem::factory()->for($bill)->create(['description' => 'Carbonara', 'total_cents' => 2000]);
    $carbonara->splits()->create(['recipient_id' => $alex->id, 'amount_cents' => 2000]);
    assignEvenly($bill, collect([$alex, $other]), 900)->update(['description' => 'Tiramisu']);
    $steak = BillItem::factory()->for($bill)->create(['description' => 'Ribeye steak', 'total_cents' => 3000]);
    $steak->splits()->create(['recipient_id' => $other->id, 'amount_cents' => 3000]);

    $paymentRequest = PaymentRequest::factory()->for($bill)->for($owner, 'owner')
        ->create(['recipient_id' => $alex->id, 'amount_cents' => 2600]);

    $response = $this->get(route('payment-requests.show', $paymentRequest->token));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('breakdown.items', 2)
            ->where('breakdown.items.0', ['description' => 'Carbonara', 'amount_cents' => 2000, 'is_shared' => false])
            ->where('breakdown.items.1', ['description' => 'Tiramisu', 'amount_cents' => 450, 'is_shared' => true])
            ->where('breakdown.extras', ['amount_cents' => 150, 'label' => 'Tax'])
    );

    $response->assertDontSee('Samwise')->assertDontSee('Ribeye steak');
});

test('the breakdown names every kind of extra on the bill', function () {
    $bill = Bill::factory()->create(['tax_cents' => 300, 'tip_cents' => 500]);
    BillModifier::factory()->for($bill)->create(['amount_cents' => 200]);
    $recipient = Recipient::factory()->create(['owner_id' => $bill->owner_id]);
    $bill->recipients()->attach($recipient);
    assignEvenly($bill, collect([$recipient]), 1000);

    $paymentRequest = PaymentRequest::factory()->for($bill)
        ->create(['recipient_id' => $recipient->id, 'owner_id' => $bill->owner_id, 'amount_cents' => 2000]);

    $this->get(route('payment-requests.show', $paymentRequest->token))->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('breakdown.extras', ['amount_cents' => 1000, 'label' => 'Tax, tip & fees'])
    );
});

test('a cancelled request\'s page carries no breakdown', function () {
    $paymentRequest = PaymentRequest::factory()->cancelled()->create();

    $this->get(route('payment-requests.show', $paymentRequest->token))->assertInertia(
        fn (AssertableInertia $page) => $page->where('breakdown', null)
    );
});

test('visiting the public page marks a sent request as viewed, once', function () {
    $paymentRequest = PaymentRequest::factory()->create();

    $this->get(route('payment-requests.show', $paymentRequest->token));
    $firstViewedAt = $paymentRequest->refresh()->viewed_at;

    expect($paymentRequest->status)->toBe(PaymentRequestStatus::Viewed);
    expect($firstViewedAt)->not->toBeNull();

    $this->travel(1)->hour();
    $this->get(route('payment-requests.show', $paymentRequest->token));

    expect($paymentRequest->refresh()->viewed_at->equalTo($firstViewedAt))->toBeTrue();
});

test('visiting a paid request\'s page does not change its status', function () {
    $paymentRequest = PaymentRequest::factory()->paid()->create();

    $this->get(route('payment-requests.show', $paymentRequest->token));

    expect($paymentRequest->refresh()->status)->toBe(PaymentRequestStatus::Paid);
});

test('an unknown token is not found', function () {
    $this->get(route('payment-requests.show', str_repeat('x', 40)))->assertNotFound();
});

test('a cancelled request\'s page still loads, showing its status', function () {
    $paymentRequest = PaymentRequest::factory()->cancelled()->create();

    $response = $this->get(route('payment-requests.show', $paymentRequest->token));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->where('status', 'cancelled')
    );
});
