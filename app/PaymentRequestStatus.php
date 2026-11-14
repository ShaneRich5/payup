<?php

namespace App;

/**
 * A payment request's lifecycle. Only `Sent`, `Viewed`, `Paid`, and
 * `Cancelled` currently have a code path that sets them — see docs/decisions.md
 * for why `PartiallyPaid` is defined but not yet reachable. Requests never
 * expire, so there is no expired state.
 */
enum PaymentRequestStatus: string
{
    case Sent = 'sent';
    case Viewed = 'viewed';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Sent',
            self::Viewed => 'Viewed',
            self::PartiallyPaid => 'Partially paid',
            self::Paid => 'Paid',
            self::Cancelled => 'Cancelled',
        };
    }
}
