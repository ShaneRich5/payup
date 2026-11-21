<?php

namespace App;

/**
 * Who caused a payment request event: the owner collecting, the payer on the
 * public page, or the app itself (a scheduled job).
 */
enum PaymentRequestEventActor: string
{
    case Owner = 'owner';
    case Payer = 'payer';
    case System = 'system';
}
