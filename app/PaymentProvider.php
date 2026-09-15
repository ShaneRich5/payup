<?php

namespace App;

enum PaymentProvider: string
{
    case Venmo = 'venmo';
    case PaypalMe = 'paypal_me';
    case CashApp = 'cash_app';
    case Zelle = 'zelle';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Venmo => 'Venmo',
            self::PaypalMe => 'PayPal.me',
            self::CashApp => 'Cash App',
            self::Zelle => 'Zelle',
            self::Other => 'Other',
        };
    }
}
