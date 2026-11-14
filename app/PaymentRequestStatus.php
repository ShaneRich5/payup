<?php

namespace App;

/**
 * A payment request's lifecycle: `Sent` → `Viewed` when the payer opens the
 * link → `ReportedPaid` when they say they've paid → `Paid` once the owner
 * confirms it. `PartiallyPaid` is defined but not yet reachable (see
 * docs/decisions.md). `Cancelled` is terminal. Requests never expire, so there
 * is no expired state.
 */
enum PaymentRequestStatus: string
{
    case Sent = 'sent';
    case Viewed = 'viewed';
    case ReportedPaid = 'reported_paid';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Sent',
            self::Viewed => 'Viewed',
            self::ReportedPaid => 'Says they paid',
            self::PartiallyPaid => 'Partially paid',
            self::Paid => 'Paid',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * Still waiting on money: anything not yet fully paid or called off.
     */
    public function isOutstanding(): bool
    {
        return ! in_array($this, [self::Paid, self::Cancelled], true);
    }

    /**
     * @return list<self>
     */
    public static function outstanding(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status): bool => $status->isOutstanding()));
    }
}
