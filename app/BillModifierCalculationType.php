<?php

namespace App;

/**
 * How a bill modifier's `value` turns into money: a flat dollar amount, or a
 * rate applied to the stage's base.
 */
enum BillModifierCalculationType: string
{
    case Fixed = 'fixed';
    case Percentage = 'percentage';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Fixed amount',
            self::Percentage => 'Percentage',
        };
    }

    /**
     * Resolve this modifier's magnitude in cents against a base, rounding to
     * the nearest cent once, here, rather than anywhere downstream.
     */
    public function resolve(string $value, int $baseCents): int
    {
        return match ($this) {
            self::Fixed => (int) round(((float) $value) * 100),
            self::Percentage => (int) round($baseCents * ((float) $value) / 100),
        };
    }
}
