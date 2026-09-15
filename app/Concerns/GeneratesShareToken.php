<?php

namespace App\Concerns;

use Illuminate\Support\Str;

/**
 * A high-entropy `token` column, generated once on create, separate from the
 * model's ULID. Used by anything opened by people with no account — a ULID is
 * time-ordered and therefore guessable in a way a random token is not.
 */
trait GeneratesShareToken
{
    protected static function bootGeneratesShareToken(): void
    {
        static::creating(function (self $model): void {
            $model->token ??= self::generateUniqueShareToken();
        });
    }

    private static function generateUniqueShareToken(): string
    {
        do {
            $token = Str::random(40);
        } while (self::where('token', $token)->exists());

        return $token;
    }
}
