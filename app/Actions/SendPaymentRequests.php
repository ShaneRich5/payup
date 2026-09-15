<?php

namespace App\Actions;

use App\Models\Bill;
use App\Models\PaymentRequest;
use App\PaymentRequestStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SendPaymentRequests
{
    public function __construct(private AllocateBillTotal $allocator) {}

    /**
     * Generate one payment request per recipient on the bill who doesn't
     * already have one, for an equal share of the bill.
     *
     * There is no `BillItemSplit` yet ([issue #9](https://github.com/ShaneRich5/payup/issues/9)),
     * so there's no record of who was assigned which item — every recipient on
     * the bill is asked for an equal share of everything, item costs included.
     * Once item splits exist, the item-subtotal share passed into the
     * allocator becomes real per-recipient assignments instead of an equal
     * split; the bill-level pool (modifiers, tax, tip) keeps allocating
     * proportionally to that share either way.
     *
     * Recipients who already have a request for this bill are skipped rather
     * than reissued — the database enforces one request per (bill, recipient)
     * for now. See docs/decisions.md.
     *
     * @return Collection<int, PaymentRequest>
     */
    public function handle(Bill $bill): Collection
    {
        return DB::transaction(function () use ($bill): Collection {
            $bill->loadMissing('recipients');

            $existingRecipientIds = $bill->paymentRequests()->pluck('recipient_id');
            $pendingRecipients = $bill->recipients->whereNotIn('id', $existingRecipientIds);

            if ($pendingRecipients->isEmpty()) {
                return new Collection;
            }

            $itemShares = $this->allocator->allocate(
                $bill->subtotal_cents,
                $pendingRecipients->pluck('id')->mapWithKeys(fn (string $id): array => [$id => 1])->all(),
            );

            $amounts = $this->allocator->handle($bill, $itemShares);

            return $pendingRecipients->map(fn ($recipient): PaymentRequest => $bill->paymentRequests()->create([
                'recipient_id' => $recipient->id,
                'owner_id' => $bill->owner_id,
                'amount_cents' => $amounts[$recipient->id],
                'currency' => $bill->currency,
                'status' => PaymentRequestStatus::Sent,
                'sent_at' => now(),
            ]));
        });
    }
}
