<?php

namespace App;

/**
 * Whether a bill modifier adds to or subtracts from its stage. Stored
 * explicitly rather than as the sign of `value`, because "-10%" is ambiguous in
 * a way that "-$10.00" is not.
 */
enum BillModifierOperation: string
{
    case Add = 'add';
    case Subtract = 'subtract';

    public function label(): string
    {
        return match ($this) {
            self::Add => 'Add',
            self::Subtract => 'Subtract',
        };
    }

    public function sign(): int
    {
        return match ($this) {
            self::Add => 1,
            self::Subtract => -1,
        };
    }
}
