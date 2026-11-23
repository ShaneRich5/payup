<?php

namespace App\Actions\Auth;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * The password was right, but the account has two-factor authentication
 * confirmed and no valid code came with it.
 *
 * Rendered as a 422 with `two_factor: true`, so a client can tell "ask for a
 * code" apart from "wrong password" without parsing messages.
 */
class TwoFactorChallengeRequired extends RuntimeException
{
    public function __construct(public readonly bool $codeWasInvalid = false)
    {
        parent::__construct($codeWasInvalid
            ? __('The provided two factor authentication code was invalid.')
            : __('A two factor authentication code is required.'));
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'two_factor' => true,
            'errors' => [
                'code' => [$this->getMessage()],
            ],
        ], 422);
    }
}
