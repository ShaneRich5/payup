<?php

namespace App\Actions;

use App\Models\Bill;
use App\Models\BillItemSplit;
use App\Models\Recipient;
use Illuminate\Support\Facades\DB;

/**
 * Take someone off a bill. They stay in the owner's address book — this is a
 * detach, not a delete.
 *
 * Their item assignments go with them: leaving those rows behind would strand
 * that cost, since nobody's share would include it any more and it would
 * quietly drop out of every request generated afterwards.
 */
class RemoveRecipientFromBill
{
    public function handle(Bill $bill, Recipient $recipient): void
    {
        DB::transaction(function () use ($bill, $recipient): void {
            $bill->recipients()->detach($recipient);

            BillItemSplit::whereIn('bill_item_id', $bill->items()->select('id'))
                ->where('recipient_id', $recipient->id)
                ->delete();
        });
    }
}
