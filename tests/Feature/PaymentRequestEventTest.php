<?php

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\PaymentRequest;
use App\Models\PaymentRequestEvent;
use App\Models\Recipient;
use App\Models\User;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use Inertia\Testing\AssertableInertia;

/**
 * A request owned by `$owner` on one of their bills, for a recipient in their
 * address book.
 */
function ownedRequest(User $owner, array $attributes = []): PaymentRequest
{
    $bill = Bill::factory()->for($owner, 'owner')->create();
    $recipient = Recipient::factory()->for($owner, 'owner')->create();
    $bill->recipients()->attach($recipient);

    return PaymentRequest::factory()
        ->for($bill)
        ->for($recipient)
        ->for($owner, 'owner')
        ->create($attributes);
}

test('sending a request logs that it was created', function () {
    $owner = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->for($owner, 'owner')->create(['subtotal_cents' => 1000, 'total_cents' => 1000]);
    $recipient = Recipient::factory()->for($owner, 'owner')->create();
    $bill->recipients()->attach($recipient);
    BillItem::factory()->for($bill)->create(['total_cents' => 1000])
        ->splits()->create(['recipient_id' => $recipient->id, 'amount_cents' => 1000]);

    $this->actingAs($owner)->post(route('bills.payment-requests.store', $bill));

    $event = PaymentRequest::sole()->events()->sole();
    expect($event->type)->toBe(PaymentRequestEventType::Created)
        ->and($event->actor)->toBe(PaymentRequestEventActor::Owner)
        ->and($event->ip_address)->toBeNull();
});

test('opening the public page logs a view with the payer\'s details', function () {
    $paymentRequest = ownedRequest(User::factory()->create());

    $this->withHeader('User-Agent', 'PayerPhone/1.0')
        ->get(route('payment-requests.show', $paymentRequest->token))
        ->assertOk();

    $event = $paymentRequest->events()->sole();
    expect($event->type)->toBe(PaymentRequestEventType::Viewed)
        ->and($event->actor)->toBe(PaymentRequestEventActor::Payer)
        ->and($event->ip_address)->toBe('127.0.0.1')
        ->and($event->user_agent)->toBe('PayerPhone/1.0');
});

test('reopening the page within the hour is the same visit, later is a new one', function () {
    $paymentRequest = ownedRequest(User::factory()->create());
    $url = route('payment-requests.show', $paymentRequest->token);

    $this->get($url);
    $this->get($url);
    expect($paymentRequest->events()->count())->toBe(1);

    $this->travel(61)->minutes();
    $this->get($url);
    expect($paymentRequest->events()->count())->toBe(2);
});

test('marking a request paid logs it with the method', function () {
    $owner = User::factory()->create();
    $paymentRequest = ownedRequest($owner);

    $this->actingAs($owner)->post(route('payment-requests.mark-paid', $paymentRequest), ['payment_method' => 'venmo']);

    $event = $paymentRequest->events()->sole();
    expect($event->type)->toBe(PaymentRequestEventType::MarkedPaid)
        ->and($event->metadata)->toBe(['payment_method' => 'venmo', 'amount_cents' => $paymentRequest->amount_cents]);
});

test('cancelling a request logs it', function () {
    $owner = User::factory()->create();
    $paymentRequest = ownedRequest($owner);

    $this->actingAs($owner)->post(route('payment-requests.cancel', $paymentRequest));

    expect($paymentRequest->events()->sole()->type)->toBe(PaymentRequestEventType::Cancelled);
});

test('the owner sees each request\'s activity on the bill page', function () {
    $owner = User::factory()->create();
    $paymentRequest = ownedRequest($owner);
    $paymentRequest->recordEvent(PaymentRequestEventType::Created, PaymentRequestEventActor::Owner);

    $this->actingAs($owner)
        ->get(route('bills.show', $paymentRequest->bill))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('bill.payment_requests.0.events.0.type', 'created')
            ->where('bill.payment_requests.0.events.0.label', 'Request sent'));
});

test('the payer never sees the activity log', function () {
    $paymentRequest = ownedRequest(User::factory()->create());
    $paymentRequest->recordEvent(PaymentRequestEventType::Created, PaymentRequestEventActor::Owner);

    $this->get(route('payment-requests.show', $paymentRequest->token))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('events')
            ->missing('activity'));
});

test('payer details are scrubbed after the retention window, the entry is kept', function () {
    $paymentRequest = ownedRequest(User::factory()->create());

    $old = $paymentRequest->recordEvent(PaymentRequestEventType::Viewed, PaymentRequestEventActor::Payer, ipAddress: '10.0.0.1', userAgent: 'Old');
    $old->forceFill(['created_at' => now()->subDays(91)])->save();
    $recent = $paymentRequest->recordEvent(PaymentRequestEventType::Viewed, PaymentRequestEventActor::Payer, ipAddress: '10.0.0.2', userAgent: 'New');

    $this->artisan('payup:scrub-payment-request-events')->assertSuccessful();

    expect($old->fresh())->ip_address->toBeNull()->user_agent->toBeNull()
        ->and($recent->fresh())->ip_address->toBe('10.0.0.2')
        ->and(PaymentRequestEvent::count())->toBe(2);
});
