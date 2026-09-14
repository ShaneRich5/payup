<?php

namespace App\Actions;

use App\Concerns\MapsBillItemInput;
use App\Models\Bill;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateBill
{
    use MapsBillItemInput;

    /**
     * @param  array{title: string, occurred_on: string, tax: string, tip: string, items: array<int, array{description: string, quantity: int, unit_price: string}>}  $data
     */
    public function handle(User $owner, array $data): Bill
    {
        return DB::transaction(function () use ($owner, $data): Bill {
            $bill = $owner->bills()->create([
                'title' => $data['title'],
                'occurred_on' => $data['occurred_on'],
                'tax_cents' => $this->toCents($data['tax']),
                'tip_cents' => $this->toCents($data['tip']),
            ]);

            $bill->items()->createMany($this->billItemAttributes($data['items']));

            $bill->recalculateTotals();
            $bill->save();

            return $bill;
        });
    }
}
