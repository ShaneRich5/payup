<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('the form asks for an invite code only when one is set', function (?string $code, bool $required) {
    config(['auth.invite_code' => $code]);

    $this->get(route('register'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('requiresInviteCode', $required));
})->with([
    'not set' => [null, false],
    'blank' => ['', false],
    'set' => ['let-me-in', true],
]);

test('registration needs the invite code when one is set', function (array $input) {
    config(['auth.invite_code' => 'let-me-in']);

    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        ...$input,
    ])->assertSessionHasErrors('invite_code');

    $this->assertGuest();
    expect(User::count())->toBe(0);
})->with([
    'missing' => [[]],
    'wrong' => [['invite_code' => 'guess']],
    'not a string' => [['invite_code' => ['let-me-in']]],
]);

test('the right invite code registers the user', function () {
    config(['auth.invite_code' => 'let-me-in']);

    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'invite_code' => 'let-me-in',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

test('without the invite code, registration does not reveal which emails have accounts', function () {
    config(['auth.invite_code' => 'let-me-in']);
    $user = User::factory()->create();

    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => $user->email,
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('invite_code')->assertSessionDoesntHaveErrors('email');
});
