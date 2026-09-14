<?php

namespace App\Actions;

use App\Concerns\MapsLineItemInput;
use App\Models\Bill;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateBill
{
    use MapsLineItemInput;

    /**
     * @param  array{merchant_name: string, occurred_on: string, line_items: array<int, array{name: string, quantity: int, unit_price: string}>}  $data
     */
    public function handle(User $organizer, array $data): Bill
    {
        return DB::transaction(function () use ($organizer, $data): Bill {
            $bill = $organizer->bills()->create([
                'merchant_name' => $data['merchant_name'],
                'occurred_on' => $data['occurred_on'],
            ]);

            $bill->lineItems()->createMany($this->lineItemAttributes($data['line_items']));

            // The organizer was almost certainly at the table. They can be removed
            // if they only picked up the cheque.
            $bill->participants()->create([
                'user_id' => $organizer->id,
                'display_name' => $organizer->name,
            ]);

            return $bill;
        });
    }
}
