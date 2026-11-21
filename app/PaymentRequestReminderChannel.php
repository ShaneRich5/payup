<?php

namespace App;

/**
 * How a payer was nudged: an email Payup sent, or a message the owner copied
 * and sent themselves in the group chat. `Sms` is reserved for later.
 */
enum PaymentRequestReminderChannel: string
{
    case Email = 'email';
    case Manual = 'manual';
    case Sms = 'sms';
}
