<?php

namespace App\Models;

use App\Concerns\GeneratesShareToken;
use App\PaymentProvider;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use App\PaymentRequestStatus;
use Database\Factories\PaymentRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * A tracked ask: "you owe this much for this bill, here is how to pay me."
 * One per recipient per bill (enforced at the database), generated when the
 * owner sends requests for a bill. Not the same thing as a `PreviewLink` —
 * this represents a real amount someone actually owes.
 *
 * @property string $id
 * @property string $bill_id
 * @property string $recipient_id
 * @property string $owner_id
 * @property string $token
 * @property int $amount_cents
 * @property string $currency
 * @property PaymentRequestStatus $status
 * @property PaymentProvider|null $payment_method
 * @property Carbon $sent_at
 * @property Carbon|null $viewed_at
 * @property Carbon|null $reported_paid_at
 * @property PaymentProvider|null $reported_payment_method
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Bill $bill
 * @property-read Recipient $recipient
 * @property-read User $owner
 * @property-read Collection<int, PaymentRequestEvent> $events
 * @property-read Collection<int, PaymentRequestPayment> $payments
 * @property-read Collection<int, PaymentRequestReminder> $reminders
 */
#[Fillable(['recipient_id', 'owner_id', 'amount_cents', 'currency', 'status', 'sent_at'])]
class PaymentRequest extends Model
{
    /** @use HasFactory<PaymentRequestFactory> */
    use GeneratesShareToken, HasFactory, HasUlids;

    /**
     * @return BelongsTo<Bill, $this>
     */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /**
     * @return BelongsTo<Recipient, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    /**
     * Who collects. Always the bill's owner today — see the open question in
     * docs/decisions.md about whether that can ever differ.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * The request's activity log, oldest first.
     *
     * @return HasMany<PaymentRequestEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentRequestEvent::class)->oldest()->orderBy('id');
    }

    /**
     * Append an entry to the activity log. Only events the payer causes on
     * the public page should pass an IP address or user agent; both are
     * scrubbed after a retention window (docs/data-model.md).
     *
     * @param  array<string, mixed>|null  $metadata
     */
    public function recordEvent(
        PaymentRequestEventType $type,
        PaymentRequestEventActor $actor,
        ?array $metadata = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?PaymentRequestReminder $reminder = null,
    ): PaymentRequestEvent {
        return $this->events()->create([
            'reminder_id' => $reminder?->id,
            'type' => $type,
            'actor' => $actor,
            'metadata' => $metadata,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
        ]);
    }

    /**
     * Money the owner has recorded as received, oldest first.
     *
     * @return HasMany<PaymentRequestPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(PaymentRequestPayment::class)->oldest()->orderBy('id');
    }

    /**
     * Every nudge sent to the payer about this request, oldest first.
     *
     * @return HasMany<PaymentRequestReminder, $this>
     */
    public function reminders(): HasMany
    {
        return $this->hasMany(PaymentRequestReminder::class)->oldest('sent_at')->orderBy('id');
    }

    /**
     * A ready-to-paste nudge in the owner's voice, for when there's no email
     * to send it to — they drop it in the group chat themselves.
     */
    public function reminderMessage(): string
    {
        return __('Hi :name, a quick reminder about :amount for :bill. You can pay me here: :url', [
            'name' => $this->recipient->name,
            'amount' => Number::currency($this->outstandingCents() / 100, in: $this->currency),
            'bill' => $this->bill->title,
            'url' => route('payment-requests.show', $this->token),
        ]);
    }

    /**
     * Everything recorded as received so far.
     */
    public function paidCents(): int
    {
        if ($this->relationLoaded('payments')) {
            return (int) $this->payments->sum('amount_cents');
        }

        return (int) $this->payments()->sum('amount_cents');
    }

    /**
     * What's still owed. The frozen `amount_cents` never changes; payments
     * only ever reduce this.
     */
    public function outstandingCents(): int
    {
        return max(0, $this->amount_cents - $this->paidCents());
    }

    /**
     * Where an open request stands on its own evidence — what's been received
     * and whether the payer has opened their link — ignoring any "I've paid"
     * claim. Used when a claim is resolved without the request being settled.
     */
    public function statusFromPayments(): PaymentRequestStatus
    {
        return match (true) {
            $this->paidCents() > 0 => PaymentRequestStatus::PartiallyPaid,
            $this->viewed_at !== null => PaymentRequestStatus::Viewed,
            default => PaymentRequestStatus::Sent,
        };
    }

    /**
     * The public page has been opened. Only advances from `Sent` — a request
     * that's already `Paid` or `Cancelled` doesn't regress just because the
     * link was opened again, and `viewed_at` records the *first* view, not the
     * latest.
     */
    public function markViewed(): void
    {
        if ($this->status !== PaymentRequestStatus::Sent) {
            return;
        }

        $this->forceFill([
            'status' => PaymentRequestStatus::Viewed,
            'viewed_at' => now(),
        ])->save();
    }

    public function markPaid(?PaymentProvider $method): void
    {
        $this->forceFill([
            'status' => PaymentRequestStatus::Paid,
            'paid_at' => now(),
            'payment_method' => $method,
        ])->save();
    }

    /**
     * The record stays — a bill's history should still show a request existed
     * and was called off, unlike a `PreviewLink`, which is just deleted.
     */
    public function cancel(): void
    {
        $this->forceFill(['status' => PaymentRequestStatus::Cancelled])->save();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'status' => PaymentRequestStatus::class,
            'payment_method' => PaymentProvider::class,
            'sent_at' => 'datetime',
            'viewed_at' => 'datetime',
            'reported_paid_at' => 'datetime',
            'reported_payment_method' => PaymentProvider::class,
            'paid_at' => 'datetime',
        ];
    }
}
