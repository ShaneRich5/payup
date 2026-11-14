<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Fortify;
use Laravel\Sanctum\NewAccessToken;

class IssueApiToken
{
    public function __construct(private readonly TwoFactorAuthenticationProvider $twoFactor)
    {
    }

    /**
     * Exchange credentials for a personal access token, for clients that
     * can't hold a session cookie (the mobile app).
     *
     * Mirrors Fortify's web login: a wrong email or password is the same
     * error either way, and an account with confirmed two-factor needs a
     * TOTP code or an unused recovery code as well. A used recovery code is
     * replaced, exactly as on the web.
     *
     * @throws ValidationException when the email or password is wrong
     * @throws TwoFactorChallengeRequired when a two-factor code is missing or wrong
     */
    public function handle(
        string $email,
        string $password,
        string $deviceName,
        ?string $code = null,
        ?string $recoveryCode = null,
    ): NewAccessToken {
        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $this->verifySecondFactor($user, $code, $recoveryCode);
        }

        return $user->createToken($deviceName);
    }

    /**
     * @throws TwoFactorChallengeRequired
     */
    private function verifySecondFactor(User $user, ?string $code, ?string $recoveryCode): void
    {
        if (blank($code) && blank($recoveryCode)) {
            throw new TwoFactorChallengeRequired;
        }

        if (filled($recoveryCode)) {
            $validRecoveryCode = collect($user->recoveryCodes())
                ->first(fn (string $candidate): bool => hash_equals($candidate, $recoveryCode));

            if ($validRecoveryCode !== null) {
                $user->replaceRecoveryCode($validRecoveryCode);
                event(new ValidTwoFactorAuthenticationCodeProvided($user));

                return;
            }
        }

        if (filled($code) && $this->twoFactor->verify(
            Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
            $code,
        )) {
            event(new ValidTwoFactorAuthenticationCodeProvided($user));

            return;
        }

        event(new TwoFactorAuthenticationFailed($user));

        throw new TwoFactorChallengeRequired(codeWasInvalid: true);
    }
}
