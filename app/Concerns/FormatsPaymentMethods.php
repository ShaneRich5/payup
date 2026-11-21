<?php

namespace App\Concerns;

use App\Models\PaymentMethod;
use App\Models\User;

trait FormatsPaymentMethods
{
    /**
     * @return list<array{id: string, provider: 'venmo'|'paypal_me'|'cash_app'|'zelle'|'other', provider_label: string, handle: string, label: string|null, is_default: bool}>
     */
    protected function paymentMethodPayload(User $user): array
    {
        return array_map(fn (PaymentMethod $method): array => [
            'id' => $method->id,
            'provider' => $method->provider->value,
            'provider_label' => $method->provider->label(),
            'handle' => $method->handle,
            'label' => $method->label,
            'is_default' => $method->is_default,
        ], array_values($user->paymentMethods->all()));
    }
}
