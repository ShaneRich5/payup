<?php

namespace App\Actions;

use App\Models\PaymentMethod;
use App\Models\User;
use App\PaymentProvider;
use Illuminate\Support\Facades\DB;

class AddPaymentMethod
{
    /**
     * Add a payment method at the end of the user's list.
     *
     * The first one a user adds becomes their default without being asked,
     * since a payer needs at least one method to see on a shared bill.
     */
    public function handle(
        User $user,
        PaymentProvider $provider,
        string $handle,
        ?string $label = null,
        bool $makeDefault = false,
    ): PaymentMethod {
        return DB::transaction(function () use ($user, $provider, $handle, $label, $makeDefault): PaymentMethod {
            $isFirst = $user->paymentMethods()->doesntExist();

            $method = $user->paymentMethods()->make([
                'provider' => $provider,
                'handle' => $handle,
                'label' => $label,
            ]);

            // Not mass-assignable on purpose: the list position is the app's to decide.
            $method->position = $user->paymentMethods()->count();
            $method->save();

            if ($isFirst || $makeDefault) {
                $method->markAsDefault();
            }

            return $method->refresh();
        });
    }
}
