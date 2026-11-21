<?php

namespace App\Actions;

use App\BillItemSplitMode;
use App\Concerns\MapsBillInput;
use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillItemSplit;
use Illuminate\Support\Facades\DB;

class UpdateBill
{
    use MapsBillInput;

    public function __construct(private AssignBillItem $assignBillItem)
    {
    }

    /**
     * Items are matched up with the ones already on the bill by id, so that
     * correcting a bill keeps who was assigned what:
     *
     * - A submitted id that belongs to this bill updates that item in place.
     *   Ids are only ever looked up among this bill's own items, so a missing,
     *   unknown or foreign id (someone else's item) is created as a new item
     *   and can never touch the item it names.
     * - An existing item whose id was not submitted is deleted, and its splits
     *   cascade with it.
     * - An item's modifiers are still replaced wholesale; nothing references a
     *   modifier's identity.
     *
     * A matched item whose total changed has its splits re-resolved — see
     * resolveSplits(). The bill is never locked here: BillPolicy refuses edits
     * to a bill with live payment requests before this runs.
     *
     * Bill-level modifiers are replaced wholesale, as nothing references them.
     *
     * @param  array{title: string, occurred_on: string, tax: string, tip: string, items: array<int, array{id?: string|null, description: string, quantity: int, unit_price: string, modifiers: array<int, array{description: string, amount: string}>}>, modifiers: array<int, array{name: string, calculation_type: string, operation: string, stage_applied_to: string, value: string}>}  $data
     */
    public function handle(Bill $bill, array $data): Bill
    {
        return DB::transaction(function () use ($bill, $data): Bill {
            $bill->update([
                'title' => $data['title'],
                'occurred_on' => $data['occurred_on'],
                'tax_cents' => $this->toCents($data['tax']),
                'tip_cents' => $this->toCents($data['tip']),
            ]);

            $this->syncItems($bill, $data['items']);

            $bill->modifiers()->reorder()->delete();
            $bill->modifiers()->createMany($this->billModifierAttributes($data['modifiers']));

            $bill->recalculateTotals();
            $bill->save();

            return $bill->refresh();
        });
    }

    /**
     * @param  array<int, array{id?: string|null, description: string, quantity: int, unit_price: string, modifiers: array<int, array{description: string, amount: string}>}>  $items
     */
    private function syncItems(Bill $bill, array $items): void
    {
        $existing = $bill->items()->with('splits')->get()->keyBy('id');
        $attributes = $this->billItemAttributes($items);

        foreach ($items as $index => $input) {
            $id = $input['id'] ?? null;

            /** @var BillItem|null $item */
            $item = $id !== null ? $existing->pull($id) : null;

            if ($item === null) {
                $item = $bill->items()->create($attributes[$index]);
            } else {
                $previousTotalCents = $item->total_cents;

                $item->update($attributes[$index]);
                $item->modifiers()->delete();

                if ($item->total_cents !== $previousTotalCents) {
                    $this->resolveSplits($item);
                }
            }

            $item->modifiers()->createMany($this->billItemModifierAttributes($input['modifiers']));
        }

        if ($existing->isNotEmpty()) {
            $bill->items()->reorder()->whereKey($existing->keys()->all())->delete();
        }
    }

    /**
     * Bring an item's splits in line with its new total, without inventing
     * money (docs/split-math.md):
     *
     * - Splits made by weight (even is stored as one share each) are re-run
     *   with the same weights, so they still sum to exactly the new total.
     * - Exact amounts are kept while they still fit inside the new total —
     *   any shortfall is the owner's, as when they were entered — and cleared
     *   once they would add up to more than the item.
     */
    private function resolveSplits(BillItem $item): void
    {
        $splits = $item->splits;

        if ($splits->isEmpty()) {
            return;
        }

        if ($splits->every(fn (BillItemSplit $split): bool => $split->shares !== null)) {
            $this->assignBillItem->handle(
                $item,
                BillItemSplitMode::Shares,
                $splits->mapWithKeys(fn (BillItemSplit $split): array => [$split->recipient_id => (int) $split->shares])->all(),
            );

            return;
        }

        if ((int) $splits->sum('amount_cents') > max($item->total_cents, 0)) {
            $item->splits()->delete();
        }
    }
}
