<?php

namespace App\Policies;

use App\Models\ReceiptUpload;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A pending receipt photo is visible only to whoever uploaded it. Anyone
 * else gets a 404, the same as someone else's bill.
 */
class ReceiptUploadPolicy
{
    /**
     * Re-read the photo, or attach it to a new bill.
     */
    public function use(User $user, ReceiptUpload $receiptUpload): Response
    {
        return $receiptUpload->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
