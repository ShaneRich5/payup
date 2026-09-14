<?php

namespace App\Actions;

use App\Concerns\MapsLineItemInput;
use App\Models\Bill;
use Illuminate\Support\Facades\DB;

class UpdateBill
{
    use MapsLineItemInput;

    /**
     * Line items are replaced wholesale rather than matched up by id. Nothing
     * references a line item yet, so there is no identity worth preserving, and
     * accepting ids from the client would mean guarding against ids belonging to
     * someone else's bill. Revisit when item assignments land.
     *
     * @param  array{merchant_name: string, occurred_on: string, line_items: array<int, array{name: string, quantity: int, unit_price: string}>}  $data
     */
    public function handle(Bill $bill, array $data): Bill
    {
        return DB::transaction(function () use ($bill, $data): Bill {
            $bill->update([
                'merchant_name' => $data['merchant_name'],
                'occurred_on' => $data['occurred_on'],
            ]);

            $bill->lineItems()->delete();
            $bill->lineItems()->createMany($this->lineItemAttributes($data['line_items']));

            return $bill->refresh();
        });
    }
}
