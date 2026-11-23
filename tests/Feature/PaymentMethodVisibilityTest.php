<?php

use App\Models\Bill;
use App\Models\PaymentMethod;
use App\Models\PaymentRequest;
use App\Models\PreviewLink;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/*
 * An owner's payment methods are public handles, but the full set is still
 * personal data. They reach exactly two kinds of visitor: someone holding a
 * live request's link, and someone holding a preview link the owner minted.
 */

test('an open request\'s link shows the owner\'s payment methods', function (string $state) {
    $owner = User::factory()->withPaymentMethod()->create();
    $factory = PaymentRequest::factory()->for($owner, 'owner');
    $paymentRequest = ($state === 'sent' ? $factory : $factory->{$state}())->create();

    $this->get(route('payment-requests.show', $paymentRequest->token))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('paymentMethods', 1));
})->with(['sent' => 'sent', 'viewed' => 'viewed']);

test('a settled or cancelled request\'s link no longer publishes payment methods', function (string $state) {
    $owner = User::factory()->withPaymentMethod()->create();
    $paymentRequest = PaymentRequest::factory()->for($owner, 'owner')->{$state}()->create();

    $this->get(route('payment-requests.show', $paymentRequest->token))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('paymentMethods', 0));
})->with(['paid' => 'paid', 'cancelled' => 'cancelled']);

test('a request\'s link only shows its own owner\'s methods', function () {
    $owner = User::factory()->withPaymentMethod()->create();
    PaymentMethod::factory()->count(2)->create(); // someone else's
    $paymentRequest = PaymentRequest::factory()->for($owner, 'owner')->create();

    $this->get(route('payment-requests.show', $paymentRequest->token))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('paymentMethods', 1)
            ->where('paymentMethods.0.id', $owner->paymentMethods()->sole()->id));
});

test('a revoked preview link stops showing payment methods', function () {
    $owner = User::factory()->withPaymentMethod()->create();
    $link = PreviewLink::factory()->for($owner)->create();
    $token = $link->token;
    $link->delete();

    $this->get(route('preview.show', $token))->assertNotFound();
});

test('the owner\'s private preview needs a signed-in owner', function () {
    $this->get(route('payment-methods.preview'))->assertRedirect(route('login'));
});

test('signed-in pages never carry another user\'s payment methods', function () {
    $owner = User::factory()->withPaymentMethod()->create();
    $bill = Bill::factory()->for($owner, 'owner')->create();
    $visitor = User::factory()->create();

    $this->actingAs($visitor)->get(route('bills.show', $bill))->assertNotFound();

    $this->actingAs($visitor)->get(route('payment-methods.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('paymentMethods', 0));

    $handle = $owner->paymentMethods()->sole()->handle;

    $this->actingAs($visitor)->get(route('dashboard'))->assertDontSee($handle, escape: false);
});

test('the api never returns another user\'s payment methods', function () {
    $owner = User::factory()->withPaymentMethod()->create();
    $method = $owner->paymentMethods()->sole();
    $visitor = User::factory()->create();

    $this->actingAs($visitor, 'sanctum')
        ->getJson(route('api.v1.payment-methods.index'))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->actingAs($visitor, 'sanctum')
        ->getJson(route('api.v1.payment-methods.show', $method))
        ->assertNotFound();
});
