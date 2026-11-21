<?php

use App\Models\PaymentMethod;
use App\Models\PaymentRequest;
use App\Models\PreviewLink;
use App\Models\User;

test('a pay link survives a whole table opening it from one network', function () {
    $paymentRequest = PaymentRequest::factory()->create();

    foreach (range(1, 60) as $attempt) {
        $this->get(route('payment-requests.show', $paymentRequest->token))->assertOk();
    }

    $this->get(route('payment-requests.show', $paymentRequest->token))->assertTooManyRequests();
});

test('guessing pay tokens is cut off after a handful of misses', function () {
    foreach (range(1, 15) as $attempt) {
        $this->get(route('payment-requests.show', str_repeat('x', 40)))->assertNotFound();
    }

    $this->get(route('payment-requests.show', str_repeat('y', 40)))->assertTooManyRequests();
});

test('misses on preview links count against the same budget as pay links', function () {
    foreach (range(1, 15) as $attempt) {
        $this->get(route('preview.show', str_repeat('x', 40)))->assertNotFound();
    }

    $link = PreviewLink::factory()->create();

    // A guesser who has spent the miss budget is locked out of real links too,
    // until the minute resets.
    $this->get(route('preview.show', $link->token))->assertTooManyRequests();
});

test('payment method and share link writes are throttled per user', function () {
    $user = User::factory()->create();

    foreach (range(1, 30) as $attempt) {
        $this->actingAs($user)
            ->post(route('preview-links.store'), ['amount' => '10.00'])
            ->assertRedirect();
    }

    $this->actingAs($user)
        ->post(route('payment-methods.store'), ['provider' => 'venmo', 'handle' => 'shane'])
        ->assertTooManyRequests();

    // Another user's allowance is untouched.
    $this->actingAs(User::factory()->create())
        ->post(route('payment-methods.store'), ['provider' => 'venmo', 'handle' => 'alex'])
        ->assertRedirect();
});

test('marking requests paid is throttled per user', function () {
    $owner = User::factory()->create();
    $paymentRequest = PaymentRequest::factory()->for($owner, 'owner')->create();

    foreach (range(1, 30) as $attempt) {
        $this->actingAs($owner)
            ->post(route('payment-requests.mark-paid', $paymentRequest))
            ->assertRedirect();
    }

    $this->actingAs($owner)
        ->post(route('payment-requests.mark-paid', $paymentRequest))
        ->assertTooManyRequests();
});

test('api request actions share the web request limit', function () {
    $owner = User::factory()->create();
    $paymentRequest = PaymentRequest::factory()->for($owner, 'owner')->create();

    foreach (range(1, 30) as $attempt) {
        $this->actingAs($owner)
            ->post(route('payment-requests.mark-paid', $paymentRequest))
            ->assertRedirect();
    }

    $this->actingAs($owner, 'sanctum')
        ->postJson(route('api.v1.payment-requests.cancel', $paymentRequest))
        ->assertTooManyRequests();
});

test('api payment method writes share the owner write limit, reads do not', function () {
    $user = User::factory()->create();
    PaymentMethod::factory()->for($user)->default()->create();

    foreach (range(1, 30) as $attempt) {
        $this->actingAs($user, 'sanctum')
            ->postJson(route('api.v1.preview-links.store'), ['amount' => '10.00'])
            ->assertCreated();
    }

    $this->actingAs($user, 'sanctum')
        ->postJson(route('api.v1.payment-methods.store'), ['provider' => 'venmo', 'handle' => 'shane'])
        ->assertTooManyRequests();

    $this->actingAs($user, 'sanctum')
        ->getJson(route('api.v1.payment-methods.index'))
        ->assertOk();
});
