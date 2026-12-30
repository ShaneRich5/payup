<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Sanctum\PersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;

/**
 * A user with real two-factor credentials, so a genuine TOTP code verifies.
 *
 * @return array{0: User, 1: string}
 */
function userWithWorkingTwoFactor(): array
{
    $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();

    $user = User::factory()->create([
        'two_factor_secret' => encrypt($secret),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-one', 'recovery-two'])),
        'two_factor_confirmed_at' => now(),
    ]);

    return [$user, $secret];
}

test('a token is issued for valid credentials', function () {
    $user = User::factory()->create();

    $response = $this->postJson(route('api.v1.auth.token.store'), [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'iPhone',
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'two_factor_enabled']])
        ->assertJsonPath('user.id', $user->id);

    expect($user->tokens()->sole()->name)->toBe('iPhone');
});

test('the issued token authenticates later requests', function () {
    $user = User::factory()->create();

    $token = $this->postJson(route('api.v1.auth.token.store'), [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'iPhone',
    ])->json('token');

    $this->withToken($token)->getJson(route('api.v1.me'))
        ->assertOk()
        ->assertJsonPath('data.email', $user->email);
});

test('a wrong password is rejected without revealing whether the email exists', function () {
    $user = User::factory()->create();

    $this->postJson(route('api.v1.auth.token.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
        'device_name' => 'iPhone',
    ])->assertUnprocessable()->assertJsonValidationErrors(['email' => __('auth.failed')]);

    $this->postJson(route('api.v1.auth.token.store'), [
        'email' => 'nobody@example.com',
        'password' => 'wrong-password',
        'device_name' => 'iPhone',
    ])->assertUnprocessable()->assertJsonValidationErrors(['email' => __('auth.failed')]);

    expect(PersonalAccessToken::count())->toBe(0);
});

test('a device name is required', function () {
    $user = User::factory()->create();

    $this->postJson(route('api.v1.auth.token.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertUnprocessable()->assertJsonValidationErrors('device_name');
});

test('an account with two-factor gets a branchable challenge instead of a token', function () {
    [$user] = userWithWorkingTwoFactor();

    $this->postJson(route('api.v1.auth.token.store'), [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'iPhone',
    ])->assertUnprocessable()
        ->assertJsonPath('two_factor', true)
        ->assertJsonValidationErrors('code');

    expect($user->tokens()->count())->toBe(0);
});

test('a valid TOTP code completes a two-factor sign-in', function () {
    [$user, $secret] = userWithWorkingTwoFactor();

    $this->postJson(route('api.v1.auth.token.store'), [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'iPhone',
        'code' => app(Google2FA::class)->getCurrentOtp($secret),
    ])->assertCreated()->assertJsonStructure(['token']);
});

test('a wrong TOTP code is rejected as a two-factor failure', function () {
    [$user] = userWithWorkingTwoFactor();

    $this->postJson(route('api.v1.auth.token.store'), [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'iPhone',
        'code' => '000000',
    ])->assertUnprocessable()->assertJsonPath('two_factor', true);

    expect($user->tokens()->count())->toBe(0);
});

test('a recovery code works once and is then replaced', function () {
    [$user] = userWithWorkingTwoFactor();

    $this->postJson(route('api.v1.auth.token.store'), [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'iPhone',
        'recovery_code' => 'recovery-one',
    ])->assertCreated();

    expect($user->fresh()->recoveryCodes())->not->toContain('recovery-one')->toContain('recovery-two');

    $this->postJson(route('api.v1.auth.token.store'), [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'iPad',
        'recovery_code' => 'recovery-one',
    ])->assertUnprocessable()->assertJsonPath('two_factor', true);
});

test('token requests are throttled per email and IP', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->postJson(route('api.v1.auth.token.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
            'device_name' => 'iPhone',
        ])->assertUnprocessable();
    }

    $this->postJson(route('api.v1.auth.token.store'), [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'iPhone',
    ])->assertTooManyRequests();

    RateLimiter::clear('api-token');
});

test('revoking the token signs out only that device', function () {
    $user = User::factory()->create();
    $phone = $user->createToken('iPhone')->plainTextToken;
    $tablet = $user->createToken('iPad')->plainTextToken;

    $this->withToken($phone)->deleteJson(route('api.v1.auth.token.destroy'))->assertNoContent();

    expect($user->tokens()->pluck('name')->all())->toBe(['iPad']);

    $this->app['auth']->forgetGuards();

    $this->withToken($tablet)->getJson(route('api.v1.me'))->assertOk();
});

test('requests without a valid token get a JSON 401', function () {
    $this->get(route('api.v1.me'))->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);

    $this->withToken('1|not-a-real-token')->getJson(route('api.v1.me'))->assertUnauthorized();
});

test('registering creates an account and returns a token', function () {
    $response = $this->postJson(route('api.v1.auth.register'), [
        'name' => 'Sam Example',
        'email' => 'sam@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'device_name' => 'Pixel',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.email', 'sam@example.com')
        ->assertJsonStructure(['token']);

    expect(User::where('email', 'sam@example.com')->sole()->tokens()->sole()->name)->toBe('Pixel');
});

test('registering validates through the same rules as the web sign-up', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson(route('api.v1.auth.register'), [
        'name' => 'Sam Example',
        'email' => 'taken@example.com',
        'password' => 'password',
        'password_confirmation' => 'different',
        'device_name' => 'Pixel',
    ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
});

test('registering over the API needs the invite code when one is set', function () {
    config(['auth.invite_code' => 'let-me-in']);
    $input = [
        'name' => 'Sam Example',
        'email' => 'sam@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'device_name' => 'Pixel',
    ];

    $this->postJson(route('api.v1.auth.register'), $input)
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors('invite_code');

    $this->postJson(route('api.v1.auth.register'), [...$input, 'invite_code' => 'let-me-in'])
        ->assertCreated()
        ->assertJsonStructure(['token']);
});

test('a token stops working 90 days after it was issued', function () {
    $user = User::factory()->create();
    $token = $user->createToken('iPhone')->plainTextToken;

    $this->travel(89)->days();
    $this->withToken($token)->getJson(route('api.v1.me'))->assertOk();

    $this->app['auth']->forgetGuards();

    $this->travel(2)->days();
    $this->withToken($token)->getJson(route('api.v1.me'))->assertUnauthorized();
});

test('expired tokens are pruned daily', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('sanctum:prune-expired --hours=24')
        ->assertSuccessful();
});
