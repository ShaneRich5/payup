<?php

namespace App\Http\Resources;

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillItemSplit;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\PaymentRequestStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * A bill and its money columns, all in integer cents. The list endpoint sends
 * the summary; a single bill adds its items, modifiers, people and what each
 * of them would be asked for (`share_cents`, from SendPaymentRequests::preview).
 *
 * @mixin Bill
 */
class BillResource extends JsonResource
{
    /**
     * Recipient id => what they would be asked for if requests went out now.
     *
     * @var array<string, int>|null
     */
    private ?array $shares = null;

    /**
     * @param  array<string, int>  $shares
     */
    public function withShares(array $shares): static
    {
        $this->shares = $shares;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isDetailed = $this->relationLoaded('items') && $this->relationLoaded('modifiers') && $this->relationLoaded('recipients');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'occurred_on' => $this->occurred_on->toDateString(),
            'currency' => $this->currency,
            'subtotal_cents' => $this->subtotal_cents,
            'tax_cents' => $this->tax_cents,
            'tip_cents' => $this->tip_cents,
            'total_cents' => $this->total_cents,
            'locked' => $this->isLockedForResource(),
            'item_count' => $this->whenCounted('items'),
            'recipient_count' => $this->whenCounted('recipients'),
            'pre_total_cents' => $this->when($isDetailed, fn (): int => $this->preTotalCents()),
            'unassigned_cents' => $this->when($isDetailed, fn (): int => $this->unassignedCents()),
            'can_send_requests' => $this->when($isDetailed && $this->shares !== null, fn (): bool => $this->canSendRequests()),
            'items' => BillItemResource::collection($this->whenLoaded('items')),
            'modifiers' => BillModifierResource::collection($this->whenLoaded('modifiers')),
            'recipients' => $this->when($isDetailed, fn (): Collection => $this->recipientPayload()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * The list endpoint selects `has_live_requests` with the query rather than
     * asking each bill separately; a single bill reads its loaded requests.
     */
    private function isLockedForResource(): bool
    {
        $hasLiveRequests = $this->resource->getAttribute('has_live_requests');

        return $hasLiveRequests !== null ? (bool) $hasLiveRequests : $this->isLocked();
    }

    /**
     * The owner (if they added themselves) first, then everyone else, each
     * with what they were assigned and what they would be asked for.
     *
     * @return Collection<int, array{id: string, name: string, is_self: bool, allocated_cents: int, share_cents: int}>
     */
    private function recipientPayload(): Collection
    {
        $allocated = $this->items
            ->flatMap(fn (BillItem $item): Collection => $item->relationLoaded('splits') ? $item->splits : collect())
            ->groupBy(fn (BillItemSplit $split): string => $split->recipient_id)
            ->map(fn (Collection $splits): int => (int) $splits->sum('amount_cents'));

        return $this->recipients
            ->sortByDesc('is_self')
            ->values()
            ->map(fn (Recipient $recipient): array => [
                'id' => $recipient->id,
                'name' => $recipient->name,
                'is_self' => $recipient->is_self,
                'allocated_cents' => (int) $allocated->get($recipient->id, 0),
                'share_cents' => $this->shares[$recipient->id] ?? 0,
            ]);
    }

    /**
     * Whether sending now would create at least one request: someone other
     * than the owner has a share and no live request yet.
     */
    private function canSendRequests(): bool
    {
        $requested = $this->paymentRequests
            ->reject(fn (PaymentRequest $paymentRequest): bool => $paymentRequest->status === PaymentRequestStatus::Cancelled)
            ->pluck('recipient_id');

        return $this->recipients->contains(
            fn (Recipient $recipient): bool => ! $recipient->is_self
                && isset($this->shares[$recipient->id])
                && ! $requested->contains($recipient->id),
        );
    }
}
