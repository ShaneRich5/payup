<?php

namespace App\Concerns;

use App\Actions\SendPaymentRequests;
use App\Http\Resources\BillResource;
use App\Models\Bill;

/**
 * The API's full bill response, shared by every endpoint that changes a bill
 * so the app can redraw it from one reply: items with their splits,
 * modifiers, people, and what each person would be asked for.
 */
trait RespondsWithDetailedBill
{
    protected function detailedBill(Bill $bill): BillResource
    {
        $bill->load('items.modifiers', 'items.splits', 'modifiers', 'recipients', 'paymentRequests');

        return (new BillResource($bill))->withShares(app(SendPaymentRequests::class)->preview($bill));
    }
}
