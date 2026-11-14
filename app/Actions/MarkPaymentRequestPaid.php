<?php

namespace App\Actions;

use App\Models\PaymentRequest;
use App\PaymentProvider;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use Illuminate\Support\Facades\DB;

class MarkPaymentRequestPaid
{
    /**
     * The owner records that a request was paid, and however the recipient
     * said they paid. This is bookkeeping, not payment processing — see
     * docs/decisions.md.
     */
    public function handle(PaymentRequest $paymentRequest, ?PaymentProvider $method): void
    {
        DB::transaction(function () use ($paymentRequest, $method): void {
            $paymentRequest->markPaid($method);

            $paymentRequest->recordEvent(
                PaymentRequestEventType::MarkedPaid,
                PaymentRequestEventActor::Owner,
                $method === null ? null : ['payment_method' => $method->value],
            );
        });
    }
}
