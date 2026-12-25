<?php

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\PaymentMethod;
use App\Models\Recipient;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('requests cannot be sent until the owner has a payment method', function () {
    $owner = User::factory()->create();
    $bill = Bill::factory()->for($owner, 'owner')->create(['subtotal_cents' => 1000, 'total_cents' => 1000]);
    $alex = Recipient::factory()->for($owner, 'owner')->create();
    $bill->recipients()->attach($alex);
    BillItem::factory()->for($bill)->create(['total_cents' => 1000])
        ->splits()->create(['recipient_id' => $alex->id, 'amount_cents' => 1000]);

    $this->actingAs($owner)
        ->from(route('bills.show', $bill))
        ->post(route('bills.payment-requests.store', $bill))
        ->assertRedirect(route('bills.show', $bill))
        ->assertSessionHasErrors(['payment_methods' => 'Add a payment method before sending requests, so people can see how to pay you.']);

    $this->assertDatabaseCount('payment_requests', 0);

    PaymentMethod::factory()->for($owner)->default()->create();

    $this->actingAs($owner)
        ->post(route('bills.payment-requests.store', $bill))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('payment_requests', 1);
});

test('the bill page says whether the owner can be paid yet', function (bool $hasPaymentMethod) {
    $owner = $hasPaymentMethod
        ? User::factory()->withPaymentMethod()->create()
        : User::factory()->create();
    $bill = Bill::factory()->for($owner, 'owner')->create();

    $this->actingAs($owner)->get(route('bills.show', $bill))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('bill.owner_has_payment_methods', $hasPaymentMethod));
})->with(['without a payment method' => false, 'with a payment method' => true]);

test('a new account sees every setup step still to do', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('onboarding', [
                'has_payment_method' => false,
                'has_recipient' => false,
                'has_bill' => false,
            ]));
});

test('setup steps tick off as their data exists', function () {
    $user = User::factory()->withPaymentMethod()->create();
    Recipient::factory()->for($user, 'owner')->create();
    Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('onboarding', [
                'has_payment_method' => true,
                'has_recipient' => true,
                'has_bill' => true,
            ]));
});

test('adding yourself to a bill does not count as adding people', function () {
    $user = User::factory()->create();
    Recipient::factory()->for($user, 'owner')->create(['is_self' => true]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('onboarding.has_recipient', false));
});

test('starting a bill says whether it is the first', function (int $existingBills, bool $isFirstBill) {
    $user = User::factory()->has(Bill::factory()->count($existingBills))->create();

    $this->actingAs($user)->get(route('bills.create'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('is_first_bill', $isFirstBill));
})->with([
    'no bills yet' => [0, true],
    'already has one' => [1, false],
]);

test('an only bill counts as the first, whatever other people have', function (string $routeName) {
    $bill = Bill::factory()->create();
    Bill::factory()->create();

    $this->actingAs($bill->owner)->get(route($routeName, $bill))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('is_first_bill', true));

    Bill::factory()->for($bill->owner, 'owner')->create();

    $this->actingAs($bill->owner)->get(route($routeName, $bill))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('is_first_bill', false));
})->with(['bills.show', 'bills.splits.index']);
