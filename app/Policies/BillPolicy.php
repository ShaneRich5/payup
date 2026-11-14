<?php

namespace App\Policies;

use App\Models\Bill;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may see a bill, and when it may still change.
 *
 * Someone else's bill is a 404, never a 403: you should not be able to learn
 * that a bill exists. A bill with live payment requests is locked, because
 * people are paying against amounts that were frozen when those requests went
 * out — see docs/decisions.md.
 */
class BillPolicy
{
    /**
     * The denial code for a locked bill, so an API client can tell "cancel
     * the requests first" apart from any other refusal.
     */
    public const string LOCKED = 'bill_locked';

    /**
     * See the bill, and send its payment requests. Sending is allowed on a
     * locked bill: it only fills in people who have no live request, using
     * the amounts the lock is holding steady.
     */
    public function view(User $user, Bill $bill): Response
    {
        return $bill->owner_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Change anything that decides what someone owes: items, modifiers, tax,
     * tip, who is on the bill, or who was assigned what.
     */
    public function update(User $user, Bill $bill): Response
    {
        if ($bill->owner_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return $bill->isLocked()
            ? Response::deny(__('Requests have gone out for this bill. Cancel them to make changes.'), self::LOCKED)
            : Response::allow();
    }
}
