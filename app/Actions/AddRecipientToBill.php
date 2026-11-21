<?php

namespace App\Actions;

use App\Models\Bill;
use App\Models\Recipient;

/**
 * Put someone on a bill, reusing them from the owner's address book when the
 * name is already known — that reuse is the point of recipients. Typing your
 * own saved name puts you on the bill, the same as "Add me".
 */
class AddRecipientToBill
{
    /**
     * @param  array{name: string, email: ?string, phone: ?string}  $details
     */
    public function handle(Bill $bill, array $details): Recipient
    {
        $recipient = $bill->owner->recipients()->firstOrCreate(
            ['name' => $details['name']],
            ['email' => $details['email'], 'phone' => $details['phone']],
        );

        $bill->recipients()->syncWithoutDetaching([$recipient->id]);

        return $recipient;
    }
}
