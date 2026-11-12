<?php

namespace App\Actions;

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\PaymentRequestStatus;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SendPaymentRequests
{
    public function __construct(private AllocateBillTotal $allocator)
    {
    }

    /**
     * Generate one payment request per recipient on the bill who doesn't
     * already have one, for what they were actually assigned.
     *
     * Each recipient's item total comes from their `BillItemSplit` rows; the
     * bill-level pool (both modifier stages, tax, tip) is then allocated on top
     * in proportion to that total. Items nobody was assigned are not requested
     * from anyone — the owner covers them. See docs/split-math.md.
     *
     * Two kinds of recipient are skipped:
     *
     * - those who already have a request for this bill, since the database
     *   enforces one request per (bill, recipient) and there is no reissue path;
     * - those with nothing assigned yet, because that same constraint would
     *   make a $0 request permanent and block ever billing them properly once
     *   they do have items. A later send picks them up.
     *
     * @return Collection<int, PaymentRequest>
     */
    public function handle(Bill $bill): Collection
    {
        return DB::transaction(function () use ($bill): Collection {
            $bill->loadMissing('items.splits', 'recipients');

            $splitTotals = $bill->items
                ->flatMap(fn (BillItem $item): EloquentCollection => $item->splits)
                ->groupBy('recipient_id')
                ->map(fn (Collection $splits): int => (int) $splits->sum('amount_cents'));

            $existingRecipientIds = $bill->paymentRequests()->pluck('recipient_id');

            $pendingRecipients = $bill->recipients
                ->whereNotIn('id', $existingRecipientIds)
                ->filter(fn (Recipient $recipient): bool => $splitTotals->get($recipient->id, 0) > 0);

            if ($pendingRecipients->isEmpty()) {
                return new Collection;
            }

            $itemShares = $pendingRecipients
                ->mapWithKeys(fn (Recipient $recipient): array => [
                    $recipient->id => $splitTotals->get($recipient->id, 0),
                ])
                ->all();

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
