<?php

use App\Models\Bill;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use App\PaymentRequestStatus;
use Inertia\Testing\AssertableInertia;

/**
 * @return array{status: PaymentRequestStatus, paid_at: DateTimeInterface}
 */
function paidState(): array
{
    return ['status' => PaymentRequestStatus::Paid, 'paid_at' => now()];
}

/**
 * A request from `$owner` to `$recipient` on a bill of its own.
 */
function requestTo(User $owner, Recipient $recipient, array $attributes = []): PaymentRequest
{
    $bill = Bill::factory()->for($owner, 'owner')->create();

    return PaymentRequest::factory()->for($bill)->for($recipient)->for($owner, 'owner')->create($attributes);
}

test('guests are sent to log in', function () {
    $this->get(route('payment-requests.index'))->assertRedirect(route('login'));
});

test('the owner sees their outstanding requests across bills, newest first', function () {
    $owner = User::factory()->create();
    $alex = Recipient::factory()->for($owner, 'owner')->create(['name' => 'Alex']);
    $older = requestTo($owner, $alex, ['sent_at' => now()->subDays(3)]);
    $newer = requestTo($owner, $alex, ['sent_at' => now()->subDay()]);
    requestTo($owner, $alex, paidState());

    $this->actingAs($owner)
        ->get(route('payment-requests.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('payment-requests/index')
            ->where('filter', 'outstanding')
            ->has('requests.data', 2)
            ->where('requests.data.0.id', $newer->id)
            ->where('requests.data.1.id', $older->id)
            ->where('requests.data.0.bill.title', $newer->bill->title));
});

test('settled shows paid and cancelled requests', function () {
    $owner = User::factory()->create();
    $alex = Recipient::factory()->for($owner, 'owner')->create();
    requestTo($owner, $alex);
    requestTo($owner, $alex, paidState());
    requestTo($owner, $alex, ['status' => PaymentRequestStatus::Cancelled]);

    $this->actingAs($owner)
        ->get(route('payment-requests.index', ['filter' => 'settled']))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('requests.data', 2));
});

test('nobody else\'s requests appear', function () {
    $owner = User::factory()->create();
    $someoneElse = User::factory()->create();
    requestTo($someoneElse, Recipient::factory()->for($someoneElse, 'owner')->create());

    $this->actingAs($owner)
        ->get(route('payment-requests.index', ['filter' => 'all']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('requests.data', 0)
            ->has('people', 0));
});

test('filtering by person narrows the list and drops the totals', function () {
    $owner = User::factory()->create();
    $alex = Recipient::factory()->for($owner, 'owner')->create(['name' => 'Alex']);
    $sam = Recipient::factory()->for($owner, 'owner')->create(['name' => 'Sam']);
    requestTo($owner, $alex, ['amount_cents' => 1000]);
    requestTo($owner, $alex, ['amount_cents' => 2400]);
    requestTo($owner, $sam, ['amount_cents' => 500]);

    $this->actingAs($owner)
        ->get(route('payment-requests.index', ['recipient' => $alex->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('requests.data', 2)
            ->where('totals', null));
});

test('totals are per status across everyone, never per person', function () {
    $owner = User::factory()->create();
    $alex = Recipient::factory()->for($owner, 'owner')->create();
    $sam = Recipient::factory()->for($owner, 'owner')->create();
    requestTo($owner, $alex, ['amount_cents' => 1000]);
    $partial = requestTo($owner, $sam, ['amount_cents' => 2000]);
    $partial->payments()->create(['amount_cents' => 500]);
    requestTo($owner, $sam, ['amount_cents' => 700, ...paidState()]);

    $this->actingAs($owner)
        ->get(route('payment-requests.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('totals.outstanding_count', 2)
            ->where('totals.outstanding_cents', 2500)
            ->where('totals.received_cents', 1200)
            ->missing('totals.by_person')
            ->missing('balances'));
});

test('the filter values are validated', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('payment-requests.index', ['filter' => 'everything']))
        ->assertSessionHasErrors('filter');
});
