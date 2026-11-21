<?php

namespace App\Actions;

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\PaymentRequestEventActor;
use App\PaymentRequestEventType;
use App\PaymentRequestStatus;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SendPaymentRequests
{
    public function __construct(private AllocateBillTotal $allocator)
    {
    }

    /**
     * Generate a request for every recipient on the bill who has something
     * assigned and no live request yet, for what they were actually assigned.
     *
     * The bill is allocated as a whole every time — items from each person's
     * `BillItemSplit` rows, plus the bill-level pool (both modifier stages, tax,
     * tip) in proportion to those items — and only then are the missing
     * requests created from their slice of it. Allocating only the people
     * being sent to in this batch would hand each batch the whole pool again
     * and charge tax, tip and fees twice. Because a bill with live requests is
     * locked (BillPolicy), the allocation can't have moved since the earlier
     * requests went out, so a reissued request asks for exactly what the
     * cancelled one did. See docs/split-math.md.
     *
     * Skipped, and never sent anything:
     *
     * - recipients who already have a live (non-cancelled) request;
     * - recipients with nothing assigned, rather than locking in a $0 ask;
     * - the owner's own entry, whose share is part of the allocation so the
     *   bill balances, but who isn't going to pay themselves.
     *
     * A request is only worth sending if the payer can see how to pay, so an
     * owner with no payment method is stopped here — for every client, web or
     * API — rather than leaving each payer at a dead end.
     *
     * @return Collection<int, PaymentRequest>
     *
     * @throws ValidationException when the owner has no payment method
     */
    public function handle(Bill $bill): Collection
    {
        if ($bill->owner->paymentMethods()->doesntExist()) {
            throw ValidationException::withMessages([
                'payment_methods' => __('Add a payment method before sending requests, so people can see how to pay you.'),
            ]);
        }

        return DB::transaction(function () use ($bill): Collection {
            $bill->loadMissing('items.splits', 'recipients');

            $itemShares = $this->itemSharesByRecipient($bill);

            if ($itemShares === []) {
                return new Collection;
            }

            $amounts = $this->allocator->handle($bill, $itemShares);

            $requestedRecipientIds = $bill->activePaymentRequests()->pluck('recipient_id');

            return $bill->recipients
                ->filter(fn (Recipient $recipient): bool => array_key_exists($recipient->id, $itemShares))
                ->reject(fn (Recipient $recipient): bool => $recipient->is_self)
                ->whereNotIn('id', $requestedRecipientIds)
                ->values()
                ->map(fn (Recipient $recipient): PaymentRequest => tap($bill->paymentRequests()->create([
                    'recipient_id' => $recipient->id,
                    'owner_id' => $bill->owner_id,
                    'amount_cents' => $amounts[$recipient->id],
                    'currency' => $bill->currency,
                    'status' => PaymentRequestStatus::Sent,
                    'sent_at' => now(),
                ]), fn (PaymentRequest $paymentRequest) => $paymentRequest->recordEvent(
                    PaymentRequestEventType::Created,
                    PaymentRequestEventActor::Owner,
                )));
        });
    }

    /**
     * What each person on the bill would be asked for if requests went out
     * now: their items plus their share of the pool. The owner's own share is
     * included, which is how the bill page shows "Your share".
     *
     * @return array<string, int> recipient id => cents
     */
    public function preview(Bill $bill): array
    {
        $bill->loadMissing('items.splits', 'recipients');

        return $this->allocator->handle($bill, $this->itemSharesByRecipient($bill));
    }

    /**
     * Each recipient on the bill's assigned item total, leaving out anyone
     * with nothing assigned.
     *
     * @return array<string, int>
     */
    private function itemSharesByRecipient(Bill $bill): array
    {
        $onBill = $bill->recipients->pluck('id')->all();

        return $bill->items
            ->flatMap(fn (BillItem $item): EloquentCollection => $item->splits)
            ->groupBy('recipient_id')
            ->map(fn (Collection $splits): int => (int) $splits->sum('amount_cents'))
            ->filter(fn (int $cents, string $recipientId): bool => $cents > 0 && in_array($recipientId, $onBill, true))
            ->all();
    }
}
