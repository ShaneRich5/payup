<?php

use App\Models\Bill;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use App\Notifications\OutstandingRequestsDigest;
use App\Notifications\PaymentReminder;
use App\PaymentRequestEventType;
use App\PaymentRequestReminderChannel;
use App\PaymentRequestStatus;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

function remindableRequest(?string $email = 'alex@example.com', array $attributes = [], ?User $owner = null): PaymentRequest
{
    $owner ??= User::factory()->create();
    $bill = Bill::factory()->for($owner, 'owner')->create(['title' => 'Dinner at Nopa']);
    $recipient = $owner->recipients()->firstWhere('name', 'Alex')
        ?? Recipient::factory()->for($owner, 'owner')->create(['name' => 'Alex', 'email' => $email]);

    return PaymentRequest::factory()->for($bill)->for($recipient)->for($owner, 'owner')
        ->create(['amount_cents' => 3354, ...$attributes]);
}

test('the owner can email a reminder to a recipient with an address', function () {
    Notification::fake();
    $paymentRequest = remindableRequest();

    $this->actingAs($paymentRequest->owner)
        ->post(route('payment-requests.remind', $paymentRequest), ['channel' => 'email'])
        ->assertRedirect();

    Notification::assertSentOnDemand(
        PaymentReminder::class,
        fn (PaymentReminder $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'alex@example.com'
            && $notification->paymentRequest->is($paymentRequest),
    );

    $reminder = $paymentRequest->reminders()->sole();
    expect($reminder->channel)->toBe(PaymentRequestReminderChannel::Email);

    $event = $paymentRequest->events()->sole();
    expect($event->type)->toBe(PaymentRequestEventType::ReminderSent)
        ->and($event->reminder_id)->toBe($reminder->id);
});

test('email reminders are limited to one a day per request', function () {
    Notification::fake();
    $paymentRequest = remindableRequest();
    $this->actingAs($paymentRequest->owner);

    $this->post(route('payment-requests.remind', $paymentRequest), ['channel' => 'email']);
    $this->post(route('payment-requests.remind', $paymentRequest), ['channel' => 'email']);

    Notification::assertSentOnDemandTimes(PaymentReminder::class, 1);
    expect($paymentRequest->reminders()->count())->toBe(1);

    $this->travel(25)->hours();
    $this->post(route('payment-requests.remind', $paymentRequest), ['channel' => 'email']);

    Notification::assertSentOnDemandTimes(PaymentReminder::class, 2);
});

test('a recipient without an email cannot be emailed', function () {
    Notification::fake();
    $paymentRequest = remindableRequest(email: null);

    $this->actingAs($paymentRequest->owner)
        ->post(route('payment-requests.remind', $paymentRequest), ['channel' => 'email']);

    Notification::assertNothingSent();
    expect($paymentRequest->reminders()->count())->toBe(0);
});

test('copying a reminder records it without sending anything', function () {
    Notification::fake();
    $paymentRequest = remindableRequest(email: null);

    $this->actingAs($paymentRequest->owner)
        ->post(route('payment-requests.remind', $paymentRequest), ['channel' => 'manual']);

    Notification::assertNothingSent();
    expect($paymentRequest->reminders()->sole()->channel)->toBe(PaymentRequestReminderChannel::Manual);
});

test('paid and cancelled requests are never reminded', function (PaymentRequestStatus $status) {
    Notification::fake();
    $paymentRequest = remindableRequest(attributes: ['status' => $status]);

    $this->actingAs($paymentRequest->owner)
        ->post(route('payment-requests.remind', $paymentRequest), ['channel' => 'email']);

    Notification::assertNothingSent();
    expect($paymentRequest->reminders()->count())->toBe(0);
})->with([PaymentRequestStatus::Paid, PaymentRequestStatus::Cancelled]);

test('another user cannot send someone else\'s reminders', function () {
    Notification::fake();
    $paymentRequest = remindableRequest();

    $this->actingAs(User::factory()->create())
        ->post(route('payment-requests.remind', $paymentRequest), ['channel' => 'email'])
        ->assertNotFound();

    Notification::assertNothingSent();
});

test('the bill page offers a ready-made reminder message', function () {
    $paymentRequest = remindableRequest();

    $this->actingAs($paymentRequest->owner)
        ->get(route('bills.show', $paymentRequest->bill))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('bill.payment_requests.0.reminder.can_email', true)
            ->where('bill.payment_requests.0.reminder.message', fn (string $message): bool => str_contains($message, '$33.54')
                && str_contains($message, 'Dinner at Nopa')
                && str_contains($message, $paymentRequest->token)));
});

test('the weekly digest lists each organizer\'s requests that have been waiting', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $waiting = remindableRequest(attributes: ['sent_at' => now()->subDays(5)], owner: $owner);
    remindableRequest(attributes: ['sent_at' => now()->subDay()], owner: $owner);
    remindableRequest(attributes: ['sent_at' => now()->subDays(5), 'status' => PaymentRequestStatus::Paid], owner: $owner);
    $quiet = User::factory()->create();

    $this->artisan('payup:send-outstanding-request-digests')->assertSuccessful();

    Notification::assertSentTo($owner, OutstandingRequestsDigest::class, fn (OutstandingRequestsDigest $digest): bool => $digest->paymentRequests->modelKeys() === [$waiting->id]);
    Notification::assertNotSentTo($quiet, OutstandingRequestsDigest::class);
});

test('organizers who opted out get no digest', function () {
    Notification::fake();
    $owner = User::factory()->create(['wants_request_digest' => false]);
    remindableRequest(attributes: ['sent_at' => now()->subDays(5)], owner: $owner);

    $this->artisan('payup:send-outstanding-request-digests')->assertSuccessful();

    Notification::assertNothingSent();
});

test('the digest can be turned off in settings', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('notifications.update'), ['wants_request_digest' => false])
        ->assertRedirect(route('notifications.edit'));

    expect($user->fresh()->wants_request_digest)->toBeFalse();
});
