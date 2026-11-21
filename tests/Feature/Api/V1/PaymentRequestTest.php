<?php

use App\Models\Bill;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use App\PaymentRequestStatus;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

function apiRequestFor(User $owner, array $attributes = []): PaymentRequest
{
    $bill = Bill::factory()->for($owner, 'owner')->create();
    $recipient = Recipient::factory()->for($owner, 'owner')->create(['email' => 'payer@example.com']);

    return PaymentRequest::factory()->for($bill)->for($recipient)->for($owner, 'owner')
        ->create(['amount_cents' => 3354, ...$attributes]);
}

test('requests are listed for the owner only, outstanding by default', function () {
    $owner = User::factory()->create();
    $open = apiRequestFor($owner);
    apiRequestFor($owner, ['status' => PaymentRequestStatus::Paid, 'paid_at' => now()]);
    apiRequestFor(User::factory()->create());
    Sanctum::actingAs($owner);

    $this->getJson(route('api.v1.payment-requests.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $open->id)
        ->assertJsonPath('data.0.outstanding_cents', 3354);
});

test('a request shows its payments and activity', function () {
    $owner = User::factory()->create();
    $paymentRequest = apiRequestFor($owner);
    Sanctum::actingAs($owner);

    $this->postJson(route('api.v1.payment-requests.mark-paid', $paymentRequest), ['amount' => '20.00'])
        ->assertOk()
        ->assertJsonPath('data.status', 'partially_paid')
        ->assertJsonPath('data.paid_cents', 2000)
        ->assertJsonPath('data.outstanding_cents', 1354)
        ->assertJsonPath('data.events.0.type', 'payment_recorded');

    $this->getJson(route('api.v1.payment-requests.show', $paymentRequest))
        ->assertOk()
        ->assertJsonPath('data.payments.0.amount_cents', 2000);
});

test('overpaying through the API is a validation error', function () {
    $owner = User::factory()->create();
    $paymentRequest = apiRequestFor($owner);
    Sanctum::actingAs($owner);

    $this->postJson(route('api.v1.payment-requests.mark-paid', $paymentRequest), ['amount' => '40.00'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');
});

test('a payer report can be dismissed', function () {
    $owner = User::factory()->create();
    $paymentRequest = apiRequestFor($owner, ['status' => PaymentRequestStatus::ReportedPaid, 'reported_paid_at' => now()]);
    Sanctum::actingAs($owner);

    $this->postJson(route('api.v1.payment-requests.dismiss-report', $paymentRequest))
        ->assertOk()
        ->assertJsonPath('data.status', 'sent');
});

test('the app can email a reminder, once a day', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $paymentRequest = apiRequestFor($owner);
    Sanctum::actingAs($owner);

    $this->postJson(route('api.v1.payment-requests.remind', $paymentRequest), ['channel' => 'email'])
        ->assertOk()
        ->assertJsonPath('data.events.0.type', 'reminder_sent');

    $this->postJson(route('api.v1.payment-requests.remind', $paymentRequest), ['channel' => 'email'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reminder');
});

test('a request is cancelled, and one with money against it is not', function () {
    $owner = User::factory()->create();
    $paymentRequest = apiRequestFor($owner);
    $partlyPaid = apiRequestFor($owner);
    $partlyPaid->payments()->create(['amount_cents' => 100]);
    Sanctum::actingAs($owner);

    $this->postJson(route('api.v1.payment-requests.cancel', $paymentRequest))
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $this->postJson(route('api.v1.payment-requests.cancel', $partlyPaid))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('payment_request');
});

test('another user\'s request is not found', function () {
    $paymentRequest = apiRequestFor(User::factory()->create());
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.payment-requests.show', $paymentRequest))->assertNotFound();
    $this->postJson(route('api.v1.payment-requests.mark-paid', $paymentRequest))->assertNotFound();
});

test('a token is required', function () {
    $this->getJson(route('api.v1.payment-requests.index'))->assertUnauthorized();
});
