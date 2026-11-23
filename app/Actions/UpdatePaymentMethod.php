<?php

namespace App\Actions;

use App\Models\PaymentMethod;
use App\PaymentProvider;

class UpdatePaymentMethod
{
    /**
     * Change a payment method's details, and optionally promote it to the
     * default. Never demotes it: un-defaulting happens only by promoting
     * another method.
     */
    public function handle(
        PaymentMethod $paymentMethod,
        PaymentProvider $provider,
        string $handle,
        ?string $label = null,
        bool $makeDefault = false,
    ): PaymentMethod {
        $paymentMethod->update([
            'provider' => $provider,
            'handle' => $handle,
            'label' => $label,
        ]);

        if ($makeDefault) {
            $paymentMethod->markAsDefault();
        }

        return $paymentMethod->refresh();
    }
}
