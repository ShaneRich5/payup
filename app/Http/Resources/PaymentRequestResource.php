<?php

namespace App\Http\Resources;

use App\Actions\SendPaymentRequestReminder;
use App\Models\PaymentRequest;
use App\Models\PaymentRequestEvent;
use App\Models\PaymentRequestPayment;
use App\PaymentRequestStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The owner's view of one payment request. The activity log, payments and
 * reminder details are included only when loaded (show, and the list), and
 * never reach the payer — they have no API access at all.
 *
 * @mixin PaymentRequest
 */
class PaymentRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isOutstanding = $this->status->isOutstanding();
        $emailAvailableAt = $isOutstanding && $this->relationLoaded('reminders')
            ? app(SendPaymentRequestReminder::class)->nextEmailAllowedAt($this->resource)
            : null;

        return [
            'id' => $this->id,
            'bill' => $this->whenLoaded('bill', fn (): array => [
                'id' => $this->bill->id,
                'title' => $this->bill->title,
                'occurred_on' => $this->bill->occurred_on->toDateString(),
            ]),
            'recipient' => $this->whenLoaded('recipient', fn (): array => [
                'id' => $this->recipient->id,
                'name' => $this->recipient->name,
                'has_email' => filled($this->recipient->email),
            ]),
            'url' => route('payment-requests.show', $this->token),
            'amount_cents' => $this->amount_cents,
            'paid_cents' => $this->whenLoaded('payments', fn (): int => $this->paidCents()),
            'outstanding_cents' => $this->whenLoaded('payments', fn (): int => $this->status === PaymentRequestStatus::Cancelled ? 0 : $this->outstandingCents()),
            'currency' => $this->currency,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'payment_method' => $this->payment_method?->value,
            'reported_payment_method' => $this->reported_payment_method?->value,
            'sent_at' => $this->sent_at->toIso8601String(),
            'viewed_at' => $this->viewed_at?->toIso8601String(),
            'reported_paid_at' => $this->reported_paid_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'reminder' => $this->when($isOutstanding && $this->relationLoaded('reminders') && $this->relationLoaded('recipient') && $this->relationLoaded('bill'), fn (): array => [
                'email_available_at' => $emailAvailableAt?->format(DATE_ATOM),
                'message' => $this->reminderMessage(),
            ]),
            'payments' => $this->whenLoaded('payments', fn (): array => $this->payments->map(fn (PaymentRequestPayment $payment): array => [
                'id' => $payment->id,
                'amount_cents' => $payment->amount_cents,
                'payment_method' => $payment->payment_method?->value,
                'recorded_at' => $payment->created_at?->toIso8601String(),
            ])->all()),
            'events' => $this->whenLoaded('events', fn (): array => $this->events->map(fn (PaymentRequestEvent $event): array => [
                'id' => $event->id,
                'type' => $event->type->value,
                'label' => $event->type->label(),
                'actor' => $event->actor->value,
                'metadata' => $event->metadata,
                'occurred_at' => $event->created_at?->toIso8601String(),
            ])->all()),
        ];
    }
}
