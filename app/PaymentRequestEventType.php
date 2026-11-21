<?php

namespace App;

/**
 * Something that happened to a payment request, recorded in its activity log.
 * The request's current state stays on `PaymentRequest.status`; this is the
 * history of how it got there.
 */
enum PaymentRequestEventType: string
{
    case Created = 'created';
    case Viewed = 'viewed';
    case ReportedPaid = 'reported_paid';
    case ReportDismissed = 'report_dismissed';
    case PaymentRecorded = 'payment_recorded';
    case MarkedPaid = 'marked_paid';
    case Cancelled = 'cancelled';
    case ReminderSent = 'reminder_sent';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Request sent',
            self::Viewed => 'Opened their link',
            self::ReportedPaid => 'Said they paid',
            self::ReportDismissed => 'Payment report dismissed',
            self::PaymentRecorded => 'Payment recorded',
            self::MarkedPaid => 'Marked paid',
            self::Cancelled => 'Request cancelled',
            self::ReminderSent => 'Reminder sent',
        };
    }
}
