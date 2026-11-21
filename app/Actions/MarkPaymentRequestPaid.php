<?php

namespace App\Actions;

use App\Models\PaymentRequest;
use App\PaymentProvider;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use App\PaymentRequestStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarkPaymentRequestPaid
{
    /**
     * The owner records money received against a request: the whole of
     * what's still owed (`$amountCents` null), or part of it. Once payments
     * add up to the frozen amount the request is `Paid`; until then it's
     * `PartiallyPaid`. Recording a payment also settles any "I've paid" claim,
     * since the owner has now checked. Bookkeeping only — see docs/decisions.md.
     *
     * @throws ValidationException when the request is already settled, or the
     *                             amount is zero or more than what's owed
     */
    public function handle(PaymentRequest $paymentRequest, ?PaymentProvider $method, ?int $amountCents = null): void
    {
        if (! $paymentRequest->status->isOutstanding()) {
            throw ValidationException::withMessages([
                'amount' => __('This request is already :status.', ['status' => strtolower($paymentRequest->status->label())]),
            ]);
        }

        $outstandingCents = $paymentRequest->outstandingCents();
        $amountCents ??= $outstandingCents;

        if ($amountCents <= 0 || $amountCents > $outstandingCents) {
            throw ValidationException::withMessages([
                'amount' => __('Enter an amount up to what is still owed.'),
            ]);
        }

        DB::transaction(function () use ($paymentRequest, $method, $amountCents, $outstandingCents): void {
            $paymentRequest->payments()->create([
                'amount_cents' => $amountCents,
                'payment_method' => $method,
            ]);

            $metadata = array_filter([
                'payment_method' => $method?->value,
                'amount_cents' => $amountCents,
            ], fn (mixed $value): bool => $value !== null);

            if ($amountCents === $outstandingCents) {
                $paymentRequest->markPaid($method);
                $paymentRequest->recordEvent(PaymentRequestEventType::MarkedPaid, PaymentRequestEventActor::Owner, $metadata);

                return;
            }

            $paymentRequest->forceFill([
                'status' => PaymentRequestStatus::PartiallyPaid,
                'reported_paid_at' => null,
                'reported_payment_method' => null,
            ])->save();

            $paymentRequest->recordEvent(PaymentRequestEventType::PaymentRecorded, PaymentRequestEventActor::Owner, $metadata);
        });
    }
}
