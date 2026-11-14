<?php

use App\Models\Bill;
use App\Models\PaymentMethod;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use App\PaymentProvider;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use App\PaymentRequestStatus;
use Inertia\Testing\AssertableInertia;

/**
 * A request whose owner accepts Venmo, so the payer has something to report.
 */
function reportableRequest(array $attributes = []): PaymentRequest
{
    $owner = User::factory()->create();
    PaymentMethod::factory()->for($owner)->create(['provider' => PaymentProvider::Venmo]);
    $bill = Bill::factory()->for($owner, 'owner')->create();
    $recipient = Recipient::factory()->for($owner, 'owner')->create();

    return PaymentRequest::factory()->for($bill)->for($recipient)->for($owner, 'owner')->create($attributes);
}

test('the payer can say they paid, without an account', function () {
    $paymentRequest = reportableRequest();

    $this->post(route('payment-requests.report-paid', $paymentRequest->token), ['payment_method' => 'venmo'])
        ->assertRedirect();

    $paymentRequest->refresh();
    expect($paymentRequest->status)->toBe(PaymentRequestStatus::ReportedPaid)
        ->and($paymentRequest->reported_payment_method)->toBe(PaymentProvider::Venmo)
        ->and($paymentRequest->paid_at)->toBeNull();

    $event = $paymentRequest->events()->sole();
    expect($event->type)->toBe(PaymentRequestEventType::ReportedPaid)
        ->and($event->actor)->toBe(PaymentRequestEventActor::Payer);
});

test('a report never makes a request paid on its own', function () {
    $paymentRequest = reportableRequest();

    $this->post(route('payment-requests.report-paid', $paymentRequest->token));
    $this->post(route('payment-requests.report-paid', $paymentRequest->token));

    expect($paymentRequest->fresh()->status)->toBe(PaymentRequestStatus::ReportedPaid)
        ->and($paymentRequest->events()->count())->toBe(1);
});

test('a report is ignored on a paid or cancelled request', function (string $state, PaymentRequestStatus $expected) {
    $paymentRequest = reportableRequest(PaymentRequest::factory()->{$state}()->raw());

    $this->post(route('payment-requests.report-paid', $paymentRequest->token))->assertRedirect();

    expect($paymentRequest->fresh()->status)->toBe($expected)
        ->and($paymentRequest->events()->count())->toBe(0);
})->with([
    'paid' => ['paid', PaymentRequestStatus::Paid],
    'cancelled' => ['cancelled', PaymentRequestStatus::Cancelled],
]);

test('the payer can only name a method the owner accepts', function () {
    $paymentRequest = reportableRequest();

    $this->post(route('payment-requests.report-paid', $paymentRequest->token), ['payment_method' => 'zelle'])
        ->assertSessionHasErrors('payment_method');

    expect($paymentRequest->fresh()->status)->toBe(PaymentRequestStatus::Sent);
});

test('reporting is rate limited', function () {
    $paymentRequest = reportableRequest(PaymentRequest::factory()->paid()->raw());
    $url = route('payment-requests.report-paid', $paymentRequest->token);

    foreach (range(1, 5) as $attempt) {
        $this->post($url)->assertRedirect();
    }

    $this->post($url)->assertTooManyRequests();
});

test('the payer\'s page says it is waiting for the owner to confirm', function () {
    $paymentRequest = reportableRequest([
        'status' => PaymentRequestStatus::ReportedPaid,
        'reported_paid_at' => now(),
        'reported_payment_method' => PaymentProvider::Venmo,
    ]);

    $this->get(route('payment-requests.show', $paymentRequest->token))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('status', 'reported_paid')
            ->where('reportedPaymentMethod', 'Venmo'));
});

test('the owner confirms a report by marking it paid', function () {
    $paymentRequest = reportableRequest(['status' => PaymentRequestStatus::ReportedPaid, 'reported_paid_at' => now()]);

    $this->actingAs($paymentRequest->owner)
        ->post(route('payment-requests.mark-paid', $paymentRequest), ['payment_method' => 'venmo']);

    expect($paymentRequest->fresh()->status)->toBe(PaymentRequestStatus::Paid);
});

test('the owner can dismiss a report, putting the request back where it was', function () {
    $paymentRequest = reportableRequest([
        'status' => PaymentRequestStatus::ReportedPaid,
        'viewed_at' => now(),
        'reported_paid_at' => now(),
        'reported_payment_method' => PaymentProvider::Venmo,
    ]);

    $this->actingAs($paymentRequest->owner)
        ->post(route('payment-requests.dismiss-report', $paymentRequest))
        ->assertRedirect();

    $paymentRequest->refresh();
    expect($paymentRequest->status)->toBe(PaymentRequestStatus::Viewed)
        ->and($paymentRequest->reported_paid_at)->toBeNull()
        ->and($paymentRequest->events()->sole()->type)->toBe(PaymentRequestEventType::ReportDismissed);
});

test('another user cannot dismiss someone else\'s report', function () {
    $paymentRequest = reportableRequest(['status' => PaymentRequestStatus::ReportedPaid, 'reported_paid_at' => now()]);

    $this->actingAs(User::factory()->create())
        ->post(route('payment-requests.dismiss-report', $paymentRequest))
        ->assertNotFound();

    expect($paymentRequest->fresh()->status)->toBe(PaymentRequestStatus::ReportedPaid);
});
