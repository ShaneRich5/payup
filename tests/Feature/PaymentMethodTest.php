<?php

use App\Models\PaymentMethod;
use App\Models\User;
use App\PaymentProvider;
use Inertia\Testing\AssertableInertia;

test('guests are redirected to the login page', function () {
    $this->get(route('payment-methods.index'))->assertRedirect(route('login'));
});

test('the payment methods page is displayed', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('payment-methods.index'));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('payment-methods/index')
            ->has('paymentMethods', 0)
            ->has('providers', count(PaymentProvider::cases()))
    );
});

test('guests are redirected to the login page from the preview', function () {
    $this->get(route('payment-methods.preview'))->assertRedirect(route('login'));
});

test('the preview page is displayed with the user\'s own payment methods', function () {
    $user = User::factory()->create();
    PaymentMethod::factory()->for($user)->default()->create(['handle' => '@mine']);

    $response = $this->actingAs($user)->get(route('payment-methods.preview'));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('payment-methods/preview')
            ->has('paymentMethods', 1)
            ->where('paymentMethods.0.handle', '@mine')
    );
});

test('the preview excludes another user\'s payment methods', function () {
    $user = User::factory()->create();
    PaymentMethod::factory()->create();

    $response = $this->actingAs($user)->get(route('payment-methods.preview'));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->has('paymentMethods', 0)
    );
});

test('a payment method is added', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('payment-methods.store'), [
        'provider' => 'venmo',
        'handle' => '@shane',
        'label' => 'Personal',
    ]);

    $response->assertSessionHasNoErrors()->assertRedirect();

    $method = PaymentMethod::sole();

    expect($method->user_id)->toBe($user->id);
    expect($method->provider)->toBe(PaymentProvider::Venmo);
    expect($method->handle)->toBe('@shane');
    expect($method->label)->toBe('Personal');
});

test('the first payment method a user adds becomes their default', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('payment-methods.store'), [
        'provider' => 'venmo',
        'handle' => '@shane',
    ])->assertSessionHasNoErrors();

    expect(PaymentMethod::sole()->is_default)->toBeTrue();
});

test('each new payment method is placed after the existing ones', function () {
    $user = User::factory()->create();

    foreach (['venmo', 'cash_app', 'zelle'] as $provider) {
        $this->actingAs($user)->post(route('payment-methods.store'), [
            'provider' => $provider,
            'handle' => 'shane',
        ])->assertSessionHasNoErrors();
    }

    expect($user->paymentMethods()->pluck('position')->all())->toBe([0, 1, 2]);
});

test('a second payment method is not the default unless requested', function () {
    $user = User::factory()->create();
    PaymentMethod::factory()->for($user)->default()->create(['provider' => PaymentProvider::Venmo]);

    $this->actingAs($user)->post(route('payment-methods.store'), [
        'provider' => 'zelle',
        'handle' => 'shane@example.com',
    ])->assertSessionHasNoErrors();

    $added = PaymentMethod::where('provider', PaymentProvider::Zelle)->sole();

    expect($added->is_default)->toBeFalse();
});

test('a payment method requires a provider and a handle', function () {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('payment-methods.store'), []);

    $response->assertInvalid(['provider', 'handle']);
    $this->assertDatabaseCount('payment_methods', 0);
});

test('an unknown provider is rejected', function () {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('payment-methods.store'), [
            'provider' => 'bitcoin',
            'handle' => '@shane',
        ]);

    $response->assertInvalid(['provider']);
    $this->assertDatabaseCount('payment_methods', 0);
});

test('a payment method is updated', function () {
    $user = User::factory()->create();
    $method = PaymentMethod::factory()->for($user)->create([
        'provider' => PaymentProvider::Venmo,
        'handle' => '@old-handle',
    ]);

    $response = $this->actingAs($user)->patch(route('payment-methods.update', $method), [
        'provider' => 'cash_app',
        'handle' => '$newhandle',
        'label' => 'Updated',
    ]);

    $response->assertSessionHasNoErrors()->assertRedirect();

    $method->refresh();

    expect($method->provider)->toBe(PaymentProvider::CashApp);
    expect($method->handle)->toBe('$newhandle');
    expect($method->label)->toBe('Updated');
});

test('a payment method is made the default and demotes the previous one', function () {
    $user = User::factory()->create();
    $current = PaymentMethod::factory()->for($user)->default()->create();
    $promoted = PaymentMethod::factory()->for($user)->create();

    $response = $this->actingAs($user)->patch(route('payment-methods.update', $promoted), [
        'provider' => $promoted->provider->value,
        'handle' => $promoted->handle,
        'is_default' => true,
    ]);

    $response->assertSessionHasNoErrors();

    expect($promoted->refresh()->is_default)->toBeTrue();
    expect($current->refresh()->is_default)->toBeFalse();
});

test('a payment method belonging to another user cannot be updated', function () {
    $user = User::factory()->create();
    $method = PaymentMethod::factory()->create(['handle' => '@untouched']);

    $response = $this->actingAs($user)->patch(route('payment-methods.update', $method), [
        'provider' => $method->provider->value,
        'handle' => '@hijacked',
    ]);

    $response->assertNotFound();
    expect($method->refresh()->handle)->toBe('@untouched');
});

test('a payment method is removed', function () {
    $user = User::factory()->create();
    $method = PaymentMethod::factory()->for($user)->create();

    $response = $this->actingAs($user)->delete(route('payment-methods.destroy', $method));

    $response->assertRedirect();
    $this->assertModelMissing($method);
});

test('a payment method belonging to another user cannot be removed', function () {
    $user = User::factory()->create();
    $method = PaymentMethod::factory()->create();

    $response = $this->actingAs($user)->delete(route('payment-methods.destroy', $method));

    $response->assertNotFound();
    $this->assertModelExists($method);
});

test('removing the default payment method does not promote another', function () {
    $user = User::factory()->create();
    $default = PaymentMethod::factory()->for($user)->default()->create();
    $other = PaymentMethod::factory()->for($user)->create();

    $this->actingAs($user)->delete(route('payment-methods.destroy', $default));

    expect($other->refresh()->is_default)->toBeFalse();
});
