<?php

namespace App\Models;

use App\BillModifierStage;
use App\PaymentRequestStatus;
use Database\Factories\BillFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $owner_id
 * @property string $title
 * @property Carbon $occurred_on
 * @property string $currency
 * @property int $subtotal_cents
 * @property int $tax_cents
 * @property int $tip_cents
 * @property int $total_cents
 * @property string|null $receipt_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, BillItem> $items
 * @property-read Collection<int, BillModifier> $modifiers
 * @property-read Collection<int, Recipient> $recipients
 * @property-read int|null $recipients_count
 * @property-read Collection<int, PaymentRequest> $paymentRequests
 * @property-read User $owner
 */
#[Fillable(['title', 'occurred_on', 'currency', 'tax_cents', 'tip_cents', 'receipt_path'])]
class Bill extends Model
{
    /** @use HasFactory<BillFactory> */
    use HasFactory, HasUlids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * The bill's items, in the order the owner entered them. Ordered on the
     * relation for the same reason as modifiers(): an eager load and a fresh
     * query have to agree, and an item added between two others on edit has
     * to stay where it was put rather than drop to the end.
     *
     * @return HasMany<BillItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BillItem::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Bill-level calculation instructions, in the order they are applied and
     * displayed. Ordered on the relation so an eager load and a fresh query
     * can't disagree about which discount comes first.
     *
     * @return HasMany<BillModifier, $this>
     */
    public function modifiers(): HasMany
    {
        return $this->hasMany(BillModifier::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Who is splitting this bill. Recipients are reusable across bills, so this
     * is a pivot rather than rows owned by the bill.
     *
     * @return BelongsToMany<Recipient, $this>
     */
    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(Recipient::class)->withTimestamps();
    }

    /**
     * @return HasMany<PaymentRequest, $this>
     */
    public function paymentRequests(): HasMany
    {
        return $this->hasMany(PaymentRequest::class);
    }

    /**
     * Every request still in play: anything not cancelled, paid ones included,
     * since money already moved against those amounts.
     *
     * @return HasMany<PaymentRequest, $this>
     */
    public function activePaymentRequests(): HasMany
    {
        return $this->paymentRequests()->where('status', '!=', PaymentRequestStatus::Cancelled);
    }

    /**
     * A bill with live requests can't change what anyone owes. The amounts in
     * those requests were frozen when they were sent; letting items, splits or
     * people change underneath them would leave the bill and the asks
     * disagreeing. Cancelling every request unlocks it.
     */
    public function isLocked(): bool
    {
        if ($this->relationLoaded('paymentRequests')) {
            return $this->paymentRequests->contains(
                fn (PaymentRequest $paymentRequest): bool => $paymentRequest->status !== PaymentRequestStatus::Cancelled,
            );
        }

        return $this->activePaymentRequests()->exists();
    }

    /**
     * Whether the owner has no other bills, which makes this their first.
     */
    public function isOwnersOnlyBill(): bool
    {
        return self::query()
            ->where('owner_id', $this->owner_id)
            ->whereKeyNot($this->getKey())
            ->doesntExist();
    }

    /**
     * Recalculate the stored money columns from the current items and
     * modifiers. Totals are stored rather than derived so a finalized bill
     * keeps the figures it was sent with, but that means every write path has
     * to come back through here.
     *
     * This also resolves and **saves** each modifier's `amount_cents`, since a
     * percentage has no meaning until there is a base to measure it against.
     * It is the one place that turns a rate into money; both callers run it
     * inside the same transaction as the write that changed the inputs.
     */
    public function recalculateTotals(): void
    {
        $subtotal = (int) $this->items()->reorder()->sum('total_cents');
        $modifiers = $this->modifiers()->get();

        $preTotal = $subtotal + $this->resolveStage($modifiers, BillModifierStage::PreTotal, $subtotal);
        $postTotalModifiers = $this->resolveStage($modifiers, BillModifierStage::PostTotal, $preTotal);

        $this->subtotal_cents = $subtotal;
        $this->total_cents = $preTotal + $this->tax_cents + $this->tip_cents + $postTotalModifiers;

        // A previously loaded relation still holds the amounts from before this
        // ran; drop it so preTotalCents() can't read a stale figure.
        $this->unsetRelation('modifiers');
    }

    /**
     * The item subtotal after the pre-total modifiers — the base every
     * post-total percentage is measured against, and the figure a receipt shows
     * above tax. Reads the stored amounts, so `modifiers` must be loaded.
     */
    public function preTotalCents(): int
    {
        return $this->subtotal_cents + $this->modifierAmountCents(BillModifierStage::PreTotal);
    }

    /**
     * The stored, resolved total of the modifiers at one stage.
     */
    public function modifierAmountCents(BillModifierStage $stage): int
    {
        return (int) $this->modifiers
            ->where('stage_applied_to', $stage)
            ->sum('amount_cents');
    }

    /**
     * The part of the items nobody was assigned: whole unassigned items, plus
     * whatever an exact-amount split left over. The owner covers it. Reads
     * the splits, so `items.splits` should be loaded.
     */
    public function unassignedCents(): int
    {
        return (int) $this->items->sum(
            fn (BillItem $item): int => $item->total_cents - (int) $item->splits->sum('amount_cents'),
        );
    }

    /**
     * Everything the bill adds on top of its items: both stages of modifiers,
     * plus tax and tip. This is the pool that gets allocated across recipients
     * when payment requests are generated.
     */
    public function billLevelAmountCents(): int
    {
        return $this->total_cents - $this->subtotal_cents;
    }

    /**
     * Resolve every modifier at one stage against that stage's base, storing
     * the result, and return their signed total.
     *
     * @param  Collection<int, BillModifier>  $modifiers
     */
    private function resolveStage(Collection $modifiers, BillModifierStage $stage, int $baseCents): int
    {
        return $modifiers
            ->where('stage_applied_to', $stage)
            ->reduce(function (int $carry, BillModifier $modifier) use ($baseCents): int {
                $modifier->amount_cents = $modifier->resolveAmountCents($baseCents);
                $modifier->save();

                return $carry + $modifier->amount_cents;
            }, 0);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'subtotal_cents' => 'integer',
            'tax_cents' => 'integer',
            'tip_cents' => 'integer',
            'total_cents' => 'integer',
        ];
    }
}
