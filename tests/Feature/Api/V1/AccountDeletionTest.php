<?php

use App\Models\Bill;
use App\Models\ReceiptUpload;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(config('filesystems.receipts_disk'));
});

test('an account is deleted with its data, photos and every device token', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $photo = ReceiptUpload::directoryFor($user).'/receipt.jpg';
    ReceiptUpload::disk()->put($photo, 'jpeg');
    $phone = $user->createToken('iPhone')->plainTextToken;
    $user->createToken('iPad');

    $this->withToken($phone)
        ->deleteJson(route('api.v1.me.destroy'), ['password' => 'password'])
        ->assertNoContent();

    expect(User::find($user->id))->toBeNull()
        ->and(Bill::find($bill->id))->toBeNull()
        ->and($user->tokens()->count())->toBe(0);
    ReceiptUpload::disk()->assertMissing($photo);
});

test('a wrong password keeps the account', function () {
    $user = User::factory()->create();
    $token = $user->createToken('iPhone')->plainTextToken;

    $this->withToken($token)
        ->deleteJson(route('api.v1.me.destroy'), ['password' => 'wrong-password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect(User::find($user->id))->not->toBeNull()
        ->and($user->tokens()->count())->toBe(1);
});

test('the password is required', function () {
    $user = User::factory()->create();
    $token = $user->createToken('iPhone')->plainTextToken;

    $this->withToken($token)
        ->deleteJson(route('api.v1.me.destroy'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
});

test('deleting needs a token', function () {
    $this->deleteJson(route('api.v1.me.destroy'), ['password' => 'password'])->assertUnauthorized();
});
