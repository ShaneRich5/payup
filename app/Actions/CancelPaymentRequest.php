<?php

namespace App\Actions;

use App\Models\PaymentRequest;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use App\PaymentRequestStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelPaymentRequest
{
    /**
     * Call off a request. The row stays, marked cancelled, rather than being
     * deleted — a bill's history should still show it existed — and the next
     * send can reissue it for the same person.
     *
     * A request with money already recorded against it can't be cancelled:
     * a reissue would ask for the full amount again and lose what was paid.
     *
     * @throws ValidationException
     */
    public function handle(PaymentRequest $paymentRequest): void
    {
        if ($paymentRequest->status === PaymentRequestStatus::Cancelled) {
            return;
        }

        if ($paymentRequest->status === PaymentRequestStatus::Paid || $paymentRequest->paidCents() > 0) {
            throw ValidationException::withMessages([
                'payment_request' => __('Money has already been recorded against this request, so it can\'t be cancelled.'),
            ]);
        }

        DB::transaction(function () use ($paymentRequest): void {
            $paymentRequest->cancel();

            $paymentRequest->recordEvent(PaymentRequestEventType::Cancelled, PaymentRequestEventActor::Owner);
        });
    }
}
