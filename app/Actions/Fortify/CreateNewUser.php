<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $this->ensureInvited($input);

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
    }

    /**
     * Whether signing up currently needs an invite code.
     */
    public static function requiresInviteCode(): bool
    {
        return filled(config('auth.invite_code'));
    }

    /**
     * Check the invite code before anything else, so someone without one can't
     * use the other errors to find out which emails have accounts.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    private function ensureInvited(array $input): void
    {
        if (! self::requiresInviteCode()) {
            return;
        }

        Validator::make($input, ['invite_code' => ['required', 'string']])->validate();

        if (! hash_equals((string) config('auth.invite_code'), $input['invite_code'])) {
            throw ValidationException::withMessages([
                'invite_code' => __('That invite code is not valid.'),
            ]);
        }
    }
}
