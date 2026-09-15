<?php

namespace App;

/**
 * A payment request's lifecycle. Only `Sent`, `Viewed`, `Paid`, and
 * `Cancelled` currently have a code path that sets them — see docs/decisions.md
 * for why `PartiallyPaid` and `Expired` are defined but not yet reachable.
 */
enum PaymentRequestStatus: string
{
    case Sent = 'sent';
    case Viewed = 'viewed';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Sent',
            self::Viewed => 'Viewed',
            self::PartiallyPaid => 'Partially paid',
            self::Paid => 'Paid',
            self::Cancelled => 'Cancelled',
            self::Expired => 'Expired',
        };
    }
}
