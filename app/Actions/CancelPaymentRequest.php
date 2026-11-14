<?php

namespace App\Actions;

use App\Models\PaymentRequest;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use Illuminate\Support\Facades\DB;

class CancelPaymentRequest
{
    /**
     * Call off a request. The row stays, marked cancelled, rather than being
     * deleted — a bill's history should still show it existed — and the next
     * send can reissue it for the same person.
     */
    public function handle(PaymentRequest $paymentRequest): void
    {
        DB::transaction(function () use ($paymentRequest): void {
            $paymentRequest->cancel();

            $paymentRequest->recordEvent(PaymentRequestEventType::Cancelled, PaymentRequestEventActor::Owner);
        });
    }
}
