<?php

namespace App;

/**
 * Whether a reminder went out. `Delivered` waits on a mail provider's
 * delivery webhook, which isn't set up yet.
 */
enum PaymentRequestReminderStatus: string
{
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Failed = 'failed';
}
