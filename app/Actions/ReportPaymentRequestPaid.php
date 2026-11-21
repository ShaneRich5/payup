<?php

namespace App\Actions;

use App\Models\PaymentRequest;
use App\PaymentProvider;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use App\PaymentRequestStatus;
use Illuminate\Support\Facades\DB;

class ReportPaymentRequestPaid
{
    /**
     * The payer says they've paid, from the public page. Only the link
     * protects that page, so a report is a claim for the owner to confirm,
     * never proof: it moves the request to `ReportedPaid`, and only the owner
     * marking it paid makes it `Paid`.
     *
     * Ignored on a request that's already paid, cancelled or reported, so a
     * double tap or a stale page can't change anything.
     *
     * @return bool whether the report was recorded
     */
    public function handle(PaymentRequest $paymentRequest, ?PaymentProvider $method, ?string $ipAddress, ?string $userAgent): bool
    {
        if (! in_array($paymentRequest->status, [PaymentRequestStatus::Sent, PaymentRequestStatus::Viewed, PaymentRequestStatus::PartiallyPaid], true)) {
            return false;
        }

        DB::transaction(function () use ($paymentRequest, $method, $ipAddress, $userAgent): void {
            $paymentRequest->forceFill([
                'status' => PaymentRequestStatus::ReportedPaid,
                'reported_paid_at' => now(),
                'reported_payment_method' => $method,
            ])->save();

            $paymentRequest->recordEvent(
                PaymentRequestEventType::ReportedPaid,
                PaymentRequestEventActor::Payer,
                $method === null ? null : ['payment_method' => $method->value],
                $ipAddress,
                $userAgent,
            );
        });

        return true;
    }
}
