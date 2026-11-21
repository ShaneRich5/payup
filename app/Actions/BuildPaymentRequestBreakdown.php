<?php

namespace App\Actions;

use App\BillModifierOperation;
use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillModifier;
use App\Models\PaymentRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * What one payment request is for: the recipient's own items, and everything
 * the bill adds on top (tax, tip, fees, discounts) as one line.
 *
 * Only this recipient's splits are loaded, so nobody else's name or amount
 * can reach a payer. The extras line is the frozen request amount minus their
 * items, so the breakdown always adds up to exactly what they were asked for.
 */
class BuildPaymentRequestBreakdown
{
    /**
     * @return array{items: list<array{description: string, amount_cents: int, is_shared: bool}>, extras: array{amount_cents: int, label: string}|null}
     */
    public function handle(PaymentRequest $paymentRequest): array
    {
        $recipientId = $paymentRequest->recipient_id;
        $bill = $paymentRequest->bill;

        $items = array_values($bill->items()
            ->whereHas('splits', fn (Builder $query) => $query->where('recipient_id', $recipientId))
            ->with(['splits' => fn (Relation $query) => $query->where('recipient_id', $recipientId)])
            ->orderBy('id')
            ->get()
            ->map(function (BillItem $item): array {
                $amountCents = (int) $item->splits->sum('amount_cents');

                return [
                    'description' => $item->description,
                    'amount_cents' => $amountCents,
                    'is_shared' => $amountCents < $item->total_cents,
                ];
            })
            ->all());

        $extrasCents = $paymentRequest->amount_cents - array_sum(array_column($items, 'amount_cents'));

        return [
            'items' => $items,
            'extras' => $extrasCents === 0 ? null : [
                'amount_cents' => $extrasCents,
                'label' => $this->extrasLabel($bill),
            ],
        ];
    }

    /**
     * Name the extras after what is actually on the bill — "Tax & tip",
     * "Tax, tip & fees" — rather than a generic "Adjustments".
     */
    private function extrasLabel(Bill $bill): string
    {
        $modifiers = $bill->modifiers()->where('amount_cents', '!=', 0)->get();

        $parts = collect([
            'tax' => $bill->tax_cents !== 0,
            'tip' => $bill->tip_cents !== 0,
            'fees' => $modifiers->contains(fn (BillModifier $modifier): bool => $modifier->operation === BillModifierOperation::Add),
            'discounts' => $modifiers->contains(fn (BillModifier $modifier): bool => $modifier->operation === BillModifierOperation::Subtract),
        ])->filter()->keys();

        if ($parts->isEmpty()) {
            return __('Adjustments');
        }

        $label = $parts->count() === 1
            ? (string) $parts->first()
            : $parts->slice(0, -1)->join(', ').' & '.$parts->last();

        return ucfirst($label);
    }
}
