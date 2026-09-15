<?php

namespace App;

/**
 * Which base a modifier is measured against. `PreTotal` modifiers resolve
 * against the item subtotal; `PostTotal` modifiers resolve against the
 * pre-total (the subtotal after the pre-total modifiers).
 */
enum BillModifierStage: string
{
    case PreTotal = 'pre_total';
    case PostTotal = 'post_total';

    public function label(): string
    {
        return match ($this) {
            self::PreTotal => 'Before the total',
            self::PostTotal => 'After the total',
        };
    }
}
