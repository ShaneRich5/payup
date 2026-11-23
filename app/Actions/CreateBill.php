<?php

namespace App\Actions;

use App\Concerns\MapsBillInput;
use App\Models\Bill;
use App\Models\BillItem;
use App\Models\ReceiptUpload;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CreateBill
{
    use MapsBillInput;

    /**
     * @param  array{title: string, occurred_on: string, tax: string, tip: string, items: array<int, array{id?: string|null, description: string, quantity: int, unit_price: string, modifiers: array<int, array{description: string, amount: string}>}>, modifiers: array<int, array{name: string, calculation_type: string, operation: string, stage_applied_to: string, value: string}>}  $data
     * @param  ReceiptUpload|null  $receipt  A scanned photo to keep with the bill; it must belong to the owner.
     */
    public function handle(User $owner, array $data, ?ReceiptUpload $receipt = null): Bill
    {
        if ($receipt !== null && $receipt->user_id !== $owner->id) {
            throw new InvalidArgumentException('A receipt photo can only be attached to its uploader\'s bill.');
        }

        return DB::transaction(function () use ($owner, $data, $receipt): Bill {
            $bill = $owner->bills()->create([
                'title' => $data['title'],
                'occurred_on' => $data['occurred_on'],
                'tax_cents' => $this->toCents($data['tax']),
                'tip_cents' => $this->toCents($data['tip']),
                'receipt_path' => $receipt?->path,
            ]);

            $items = $bill->items()->createMany($this->billItemAttributes($data['items']));

            $items->each(function (BillItem $item, int $index) use ($data): void {
                $item->modifiers()->createMany(
                    $this->billItemModifierAttributes($data['items'][$index]['modifiers']),
                );
            });

            $bill->modifiers()->createMany($this->billModifierAttributes($data['modifiers']));

            $bill->recalculateTotals();
            $bill->save();

            // The photo now belongs to the bill; the pending row is done.
            $receipt?->delete();

            return $bill;
        });
    }
}
