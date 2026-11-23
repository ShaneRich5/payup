<?php

use App\Models\PaymentMethod;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('the first payment method becomes the default, the second does not', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.payment-methods.store'), ['provider' => 'venmo', 'handle' => 'shane'])
        ->assertCreated()
        ->assertJsonPath('data.is_default', true)
        ->assertJsonPath('data.provider_label', 'Venmo')
        ->assertJsonPath('data.position', 0);

    $this->postJson(route('api.v1.payment-methods.store'), ['provider' => 'cash_app', 'handle' => 'shane'])
        ->assertCreated()
        ->assertJsonPath('data.is_default', false)
        ->assertJsonPath('data.position', 1);
});

test('updating with is_default promotes it and demotes the old default', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $first = $this->postJson(route('api.v1.payment-methods.store'), ['provider' => 'venmo', 'handle' => 'shane'])->json('data.id');
    $second = $this->postJson(route('api.v1.payment-methods.store'), ['provider' => 'zelle', 'handle' => 'shane@example.com'])->json('data.id');

    $this->patchJson(route('api.v1.payment-methods.update', $second), [
        'provider' => 'zelle',
        'handle' => 'shane@example.com',
        'is_default' => true,
    ])->assertOk()->assertJsonPath('data.is_default', true);

    expect(PaymentMethod::find($first)->is_default)->toBeFalse();
});

test('an unknown provider is rejected', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.payment-methods.store'), ['provider' => 'zele', 'handle' => 'shane'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('provider');
});

test('the list is the user\'s own methods in display order', function () {
    $user = User::factory()->create();
    PaymentMethod::factory()->for($user)->create(['position' => 1, 'handle' => 'second']);
    PaymentMethod::factory()->for($user)->create(['position' => 0, 'handle' => 'first']);
    PaymentMethod::factory()->create(['handle' => 'not-mine']);
    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.payment-methods.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.handle', 'first')
        ->assertJsonPath('data.1.handle', 'second');
});

test('another user\'s payment method is a 404 for every action', function () {
    $theirs = PaymentMethod::factory()->create(['handle' => 'theirs']);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.payment-methods.show', $theirs))->assertNotFound();
    $this->patchJson(route('api.v1.payment-methods.update', $theirs), ['provider' => 'venmo', 'handle' => 'hijacked'])->assertNotFound();
    $this->deleteJson(route('api.v1.payment-methods.destroy', $theirs))->assertNotFound();

    expect($theirs->fresh()->handle)->toBe('theirs');
});

test('the provider list is available for a picker', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.payment-providers.index'))
        ->assertOk()
        ->assertJsonFragment(['value' => 'venmo', 'label' => 'Venmo']);
});
