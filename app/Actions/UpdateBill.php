<?php

namespace App\Actions;

use App\Concerns\MapsBillInput;
use App\Models\Bill;
use App\Models\BillItem;
use Illuminate\Support\Facades\DB;

class UpdateBill
{
    use MapsBillInput;

    /**
     * Items (and their modifiers) are replaced wholesale rather than matched up
     * by id, since accepting ids from the client would mean guarding against
     * ids belonging to someone else's bill.
     *
     * The cost is that an item's splits are deleted along with it (they cascade
     * off `bill_items`), so correcting a bill clears who was assigned what and
     * the owner re-assigns afterwards. Matching items up by id to preserve
     * assignments only helps when an item survives an edit unchanged, which is
     * not worth the identity-guarding it would require until editing a
     * fully-assigned bill turns out to be common.
     *
     * Bill-level modifiers are replaced the same way and for the same reason.
     *
     * @param  array{title: string, occurred_on: string, tax: string, tip: string, items: array<int, array{description: string, quantity: int, unit_price: string, modifiers: array<int, array{description: string, amount: string}>}>, modifiers: array<int, array{name: string, calculation_type: string, operation: string, stage_applied_to: string, value: string}>}  $data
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

            $bill->items()->delete();
            $items = $bill->items()->createMany($this->billItemAttributes($data['items']));

            $items->each(function (BillItem $item, int $index) use ($data): void {
                $item->modifiers()->createMany(
                    $this->billItemModifierAttributes($data['items'][$index]['modifiers']),
                );
            });

            $bill->modifiers()->reorder()->delete();
            $bill->modifiers()->createMany($this->billModifierAttributes($data['modifiers']));

            $bill->recalculateTotals();
            $bill->save();

            return $bill->refresh();
        });
    }
}
