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
     * by id. Nothing references a bill item yet, so no identity is worth
     * preserving, and accepting ids from the client would mean guarding against
     * ids belonging to someone else's bill. Revisit when item splits land.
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
