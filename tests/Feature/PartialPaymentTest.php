<?php

use App\Models\Bill;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use App\PaymentProvider;
use App\PaymentRequestEventType;
use App\PaymentRequestStatus;
use Inertia\Testing\AssertableInertia;

function requestFor3354(array $attributes = []): PaymentRequest
{
    $owner = User::factory()->create();
    $bill = Bill::factory()->for($owner, 'owner')->create();
    $recipient = Recipient::factory()->for($owner, 'owner')->create();

    return PaymentRequest::factory()->for($bill)->for($recipient)->for($owner, 'owner')
        ->create(['amount_cents' => 3354, ...$attributes]);
}

test('recording part of a payment leaves the request partially paid', function () {
    $paymentRequest = requestFor3354();

    $this->actingAs($paymentRequest->owner)
        ->post(route('payment-requests.mark-paid', $paymentRequest), ['amount' => '20.00', 'payment_method' => 'venmo'])
        ->assertRedirect();

    $paymentRequest->refresh();
    expect($paymentRequest->status)->toBe(PaymentRequestStatus::PartiallyPaid)
        ->and($paymentRequest->amount_cents)->toBe(3354)
        ->and($paymentRequest->paidCents())->toBe(2000)
        ->and($paymentRequest->outstandingCents())->toBe(1354)
        ->and($paymentRequest->paid_at)->toBeNull()
        ->and($paymentRequest->payments()->sole()->payment_method)->toBe(PaymentProvider::Venmo)
        ->and($paymentRequest->events()->sole()->type)->toBe(PaymentRequestEventType::PaymentRecorded);
});

test('payments that add up to the amount make it paid', function () {
    $paymentRequest = requestFor3354();
    $this->actingAs($paymentRequest->owner);

    $this->post(route('payment-requests.mark-paid', $paymentRequest), ['amount' => '20.00']);
    $this->post(route('payment-requests.mark-paid', $paymentRequest), ['amount' => '13.54']);

    $paymentRequest->refresh();
    expect($paymentRequest->status)->toBe(PaymentRequestStatus::Paid)
        ->and($paymentRequest->paid_at)->not->toBeNull()
        ->and($paymentRequest->payments()->pluck('amount_cents')->all())->toBe([2000, 1354]);
});

test('marking paid without an amount records whatever is still owed', function () {
    $paymentRequest = requestFor3354();
    $this->actingAs($paymentRequest->owner);

    $this->post(route('payment-requests.mark-paid', $paymentRequest), ['amount' => '20.00']);
    $this->post(route('payment-requests.mark-paid', $paymentRequest));

    expect($paymentRequest->fresh()->status)->toBe(PaymentRequestStatus::Paid)
        ->and($paymentRequest->payments()->get()->last()->amount_cents)->toBe(1354);
});

test('overpaying is rejected', function () {
    $paymentRequest = requestFor3354();

    $this->actingAs($paymentRequest->owner)
        ->post(route('payment-requests.mark-paid', $paymentRequest), ['amount' => '33.55'])
        ->assertSessionHasErrors('amount');

    expect($paymentRequest->payments()->count())->toBe(0)
        ->and($paymentRequest->fresh()->status)->toBe(PaymentRequestStatus::Sent);
});

test('nothing more can be recorded on a paid request', function () {
    $paymentRequest = requestFor3354(['status' => PaymentRequestStatus::Paid, 'paid_at' => now()]);

    $this->actingAs($paymentRequest->owner)
        ->post(route('payment-requests.mark-paid', $paymentRequest), ['amount' => '1.00'])
        ->assertSessionHasErrors('amount');
});

test('a part payment settles an outstanding I have paid claim', function () {
    $paymentRequest = requestFor3354(['status' => PaymentRequestStatus::ReportedPaid, 'reported_paid_at' => now()]);

    $this->actingAs($paymentRequest->owner)
        ->post(route('payment-requests.mark-paid', $paymentRequest), ['amount' => '10.00']);

    expect($paymentRequest->fresh())
        ->status->toBe(PaymentRequestStatus::PartiallyPaid)
        ->reported_paid_at->toBeNull();
});

test('dismissing a claim on a part-paid request keeps it part paid', function () {
    $paymentRequest = requestFor3354();
    $paymentRequest->payments()->create(['amount_cents' => 1000]);
    $paymentRequest->forceFill(['status' => PaymentRequestStatus::ReportedPaid, 'reported_paid_at' => now()])->save();

    $this->actingAs($paymentRequest->owner)->post(route('payment-requests.dismiss-report', $paymentRequest));

    expect($paymentRequest->fresh()->status)->toBe(PaymentRequestStatus::PartiallyPaid);
});

test('a request with money against it cannot be cancelled', function () {
    $paymentRequest = requestFor3354();
    $this->actingAs($paymentRequest->owner);
    $this->post(route('payment-requests.mark-paid', $paymentRequest), ['amount' => '5.00']);

    $this->post(route('payment-requests.cancel', $paymentRequest))->assertRedirect();

    expect($paymentRequest->fresh()->status)->toBe(PaymentRequestStatus::PartiallyPaid);
});

test('the payer sees how much has been received', function () {
    $paymentRequest = requestFor3354();
    $paymentRequest->payments()->create(['amount_cents' => 2000]);
    $paymentRequest->forceFill(['status' => PaymentRequestStatus::PartiallyPaid])->save();

    $this->get(route('payment-requests.show', $paymentRequest->token))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('amountCents', 3354)
            ->where('paidCents', 2000));
});

test('the owner sees what is outstanding on the bill page', function () {
    $paymentRequest = requestFor3354();
    $paymentRequest->payments()->create(['amount_cents' => 2000]);

    $this->actingAs($paymentRequest->owner)
        ->get(route('bills.show', $paymentRequest->bill))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('bill.payment_requests.0.paid_cents', 2000)
            ->where('bill.payment_requests.0.outstanding_cents', 1354));
});
