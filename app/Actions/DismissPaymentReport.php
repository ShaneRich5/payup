<?php

namespace App\Actions;

use App\Models\PaymentRequest;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use App\PaymentRequestStatus;
use Illuminate\Support\Facades\DB;

class DismissPaymentReport
{
    /**
     * The owner hasn't received what the payer said they sent. The request
     * goes back to where it was before the report, and the payer can report
     * again once they've actually paid.
     */
    public function handle(PaymentRequest $paymentRequest): void
    {
        if ($paymentRequest->status !== PaymentRequestStatus::ReportedPaid) {
            return;
        }

        DB::transaction(function () use ($paymentRequest): void {
            $paymentRequest->forceFill([
                'status' => $paymentRequest->viewed_at === null ? PaymentRequestStatus::Sent : PaymentRequestStatus::Viewed,
                'reported_paid_at' => null,
                'reported_payment_method' => null,
            ])->save();

            $paymentRequest->recordEvent(PaymentRequestEventType::ReportDismissed, PaymentRequestEventActor::Owner);
        });
    }
}
