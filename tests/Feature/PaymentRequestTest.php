<?php

use App\Models\Bill;
use App\Models\PaymentMethod;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use App\PaymentProvider;
use App\PaymentRequestStatus;
use Inertia\Testing\AssertableInertia;

test('guests cannot send payment requests', function () {
    $bill = Bill::factory()->create();

    $this->post(route('bills.payment-requests.store', $bill))
        ->assertRedirect(route('login'));

    $this->assertDatabaseCount('payment_requests', 0);
});

test('sending requests creates one per recipient for an equal share of the bill', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create([
        'subtotal_cents' => 3000,
        'total_cents' => 4000,
    ]);
    $recipients = Recipient::factory()->for($user, 'owner')->count(3)->create();
    $bill->recipients()->attach($recipients);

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
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $recipients = Recipient::factory()->for($user, 'owner')->count(2)->create();
    $bill->recipients()->attach($recipients);

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));
    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));

    $this->assertDatabaseCount('payment_requests', 2);
});

test('a new recipient added later gets a request without disturbing existing ones', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $first = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($first);

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));
    $existingToken = PaymentRequest::sole()->token;

    $second = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($second);
    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill));

    $this->assertDatabaseCount('payment_requests', 2);
    expect(PaymentRequest::where('recipient_id', $first->id)->sole()->token)->toBe($existingToken);
});

test('a bill with no recipients sends nothing', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('payment_requests', 0);
});

test('payment requests cannot be sent for a bill owned by someone else', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->create();
    $recipient = Recipient::factory()->create();
    $bill->recipients()->attach($recipient);

    $this->actingAs($user)->post(route('bills.payment-requests.store', $bill))
        ->assertNotFound();

    $this->assertDatabaseCount('payment_requests', 0);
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
