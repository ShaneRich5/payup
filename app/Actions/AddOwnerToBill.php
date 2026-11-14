<?php

namespace App\Actions;

use App\Models\Bill;
use App\Models\Recipient;

/**
 * Put the bill's owner on their own bill, so they can take a share of what
 * they ate like anyone else. Their share counts towards the allocation — the
 * bill balances — but nobody sends them a payment request.
 */
class AddOwnerToBill
{
    public function handle(Bill $bill): Recipient
    {
        $recipient = $bill->owner->selfRecipient();

        $bill->recipients()->syncWithoutDetaching([$recipient->id]);

        return $recipient;
    }
}
