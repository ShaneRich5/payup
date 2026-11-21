<?php

namespace App\Actions;

use App\Models\PaymentRequest;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;

class RecordPaymentRequestView
{
    /**
     * Repeat opens within this window are one visit, not a new log entry, so
     * a payer refreshing the page doesn't flood the activity log.
     */
    private const int REPEAT_VIEW_WINDOW_MINUTES = 60;

    /**
     * The payer opened their link. A `Sent` request becomes `Viewed` (the
     * status never regresses from anything later), and the visit is logged —
     * the first one always, later ones at most once an hour.
     */
    public function handle(PaymentRequest $paymentRequest, ?string $ipAddress, ?string $userAgent): void
    {
        $paymentRequest->markViewed();

        $viewedRecently = $paymentRequest->events()
            ->where('type', PaymentRequestEventType::Viewed)
            ->where('created_at', '>=', now()->subMinutes(self::REPEAT_VIEW_WINDOW_MINUTES))
            ->exists();

        if ($viewedRecently) {
            return;
        }

        $paymentRequest->recordEvent(
            PaymentRequestEventType::Viewed,
            PaymentRequestEventActor::Payer,
            ipAddress: $ipAddress,
            userAgent: $userAgent,
        );
    }
}
