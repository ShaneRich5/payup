<?php

namespace App\Concerns;

use App\Actions\SendPaymentRequestReminder;
use App\Models\PaymentRequest;
use App\Models\PaymentRequestEvent;
use App\PaymentRequestStatus;

/**
 * The owner's view of a payment request, shared by the bill page and the
 * cross-bill requests list so the two can't drift apart. Never used on the
 * public page — this includes the activity log, which the payer never sees.
 * Expects `bill`, `recipient`, `events`, `payments` and `reminders` loaded.
 */
trait FormatsPaymentRequests
{
    /**
     * @return array{id: string, recipient_name: string, amount_cents: int, paid_cents: int, outstanding_cents: int, status: string, status_label: string, url: string, reported_payment_method: string|null, reminder: array{can_email: bool, email_available_at: string|null, message: string}|null, events: list<array{id: string, type: string, label: string, actor: string, payment_method: string|null, amount_cents: int|null, occurred_at: string|null}>}
     */
    protected function ownerPaymentRequestPayload(PaymentRequest $paymentRequest): array
    {
        return [
            'id' => $paymentRequest->id,
            'recipient_name' => $paymentRequest->recipient->name,
            'amount_cents' => $paymentRequest->amount_cents,
            'paid_cents' => $paymentRequest->paidCents(),
            'outstanding_cents' => $paymentRequest->status === PaymentRequestStatus::Cancelled ? 0 : $paymentRequest->outstandingCents(),
            'status' => $paymentRequest->status->value,
            'status_label' => $paymentRequest->status->label(),
            'url' => route('payment-requests.show', $paymentRequest->token),
            'reported_payment_method' => $paymentRequest->reported_payment_method?->value,
            'reminder' => $this->reminderPayload($paymentRequest),
            'events' => array_values($paymentRequest->events->map(fn (PaymentRequestEvent $event): array => [
                'id' => $event->id,
                'type' => $event->type->value,
                'label' => $event->type->label(),
                'actor' => $event->actor->value,
                'payment_method' => isset($event->metadata['payment_method']) ? (string) $event->metadata['payment_method'] : null,
                'amount_cents' => isset($event->metadata['amount_cents']) ? (int) $event->metadata['amount_cents'] : null,
                'occurred_at' => $event->created_at?->toIso8601String(),
            ])->all()),
        ];
    }

    /**
     * What the owner can do to nudge this payer, or null once there's
     * nothing left to chase.
     *
     * @return array{can_email: bool, email_available_at: string|null, message: string}|null
     */
    private function reminderPayload(PaymentRequest $paymentRequest): ?array
    {
        if (! $paymentRequest->status->isOutstanding()) {
            return null;
        }

        $emailAvailableAt = app(SendPaymentRequestReminder::class)->nextEmailAllowedAt($paymentRequest);

        return [
            'can_email' => filled($paymentRequest->recipient->email),
            'email_available_at' => $emailAvailableAt === null ? null : $emailAvailableAt->format(DATE_ATOM),
            'message' => $paymentRequest->reminderMessage(),
        ];
    }
}
