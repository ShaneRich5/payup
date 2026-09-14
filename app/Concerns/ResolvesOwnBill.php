<?php

namespace App\Concerns;

use App\Models\Bill;
use Illuminate\Http\Request;

trait ResolvesOwnBill
{
    /**
     * Resolve a bill through the current user's own bills, so a bill belonging to
     * anyone else is indistinguishable from one that does not exist.
     *
     * Move this to a policy once bills become visible to their participants and
     * "may view" stops meaning "organized it".
     */
    protected function findOwnBill(Request $request, string $id): Bill
    {
        return $request->user()->bills()->findOrFail($id);
    }
}
