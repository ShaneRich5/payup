<?php

namespace App\Actions;

use App\Models\PaymentRequest;
use App\Models\PaymentRequestReminder;
use App\Notifications\PaymentReminder;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use App\PaymentRequestReminderChannel;
use App\PaymentRequestReminderStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class SendPaymentRequestReminder
{
    /**
     * At most one emailed reminder per request in this window, so the owner
     * can't (even by accident) flood someone's inbox.
     */
    private const int EMAIL_COOLDOWN_HOURS = 24;

    /**
     * Nudge the payer about a request that's still outstanding.
     *
     * - `Email`: Payup emails the recipient their pay link. Needs an email
     *   address on the recipient, and is limited to one a day.
     * - `Manual`: the owner copied a ready-made message to send themselves;
     *   this only records that they did.
     *
     * Either way the reminder is logged, with a `reminder_sent` event.
     *
     * @throws ValidationException
     */
    public function handle(PaymentRequest $paymentRequest, PaymentRequestReminderChannel $channel): PaymentRequestReminder
    {
        if (! $paymentRequest->status->isOutstanding()) {
            throw ValidationException::withMessages([
                'reminder' => __('This request is already :status.', ['status' => strtolower($paymentRequest->status->label())]),
            ]);
        }

        if ($channel === PaymentRequestReminderChannel::Email) {
            $this->guardEmail($paymentRequest);
        }

        if ($channel === PaymentRequestReminderChannel::Sms) {
            throw ValidationException::withMessages(['channel' => __('Text reminders aren\'t available yet.')]);
        }

        return DB::transaction(function () use ($paymentRequest, $channel): PaymentRequestReminder {
            $reminder = $paymentRequest->reminders()->create([
                'channel' => $channel,
                'status' => PaymentRequestReminderStatus::Sent,
                'sent_at' => now(),
            ]);

            if ($channel === PaymentRequestReminderChannel::Email) {
                Notification::route('mail', $paymentRequest->recipient->email)
                    ->notify(new PaymentReminder($paymentRequest));
            }

            $paymentRequest->recordEvent(
                PaymentRequestEventType::ReminderSent,
                PaymentRequestEventActor::Owner,
                ['channel' => $channel->value],
                reminder: $reminder,
            );

            return $reminder;
        });
    }

    /**
     * When the next email reminder may go out, or null if one may go now.
     */
    public function nextEmailAllowedAt(PaymentRequest $paymentRequest): ?\DateTimeInterface
    {
        $lastSentAt = $paymentRequest->relationLoaded('reminders')
            ? $paymentRequest->reminders
                ->where('channel', PaymentRequestReminderChannel::Email)
                ->max('sent_at')
            : $paymentRequest->reminders()
                ->where('channel', PaymentRequestReminderChannel::Email)
                ->max('sent_at');

        if ($lastSentAt === null) {
            return null;
        }

        $allowedAt = now()->parse($lastSentAt)->addHours(self::EMAIL_COOLDOWN_HOURS);

        return $allowedAt->isFuture() ? $allowedAt : null;
    }

    /**
     * @throws ValidationException
     */
    private function guardEmail(PaymentRequest $paymentRequest): void
    {
        if (blank($paymentRequest->recipient->email)) {
            throw ValidationException::withMessages([
                'reminder' => __(':name has no email address. Copy a reminder to send them instead.', ['name' => $paymentRequest->recipient->name]),
            ]);
        }

        if ($this->nextEmailAllowedAt($paymentRequest) !== null) {
            throw ValidationException::withMessages([
                'reminder' => __('A reminder already went to :name today.', ['name' => $paymentRequest->recipient->name]),
            ]);
        }
    }
}
