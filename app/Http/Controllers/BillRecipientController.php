<?php

namespace App\Http\Controllers;

use App\Actions\AddOwnerToBill;
use App\Http\Requests\BillRecipientRequest;
use App\Models\Bill;
use App\Models\BillItemSplit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class BillRecipientController extends Controller
{
    /**
     * Put someone on a bill, reusing them from the owner's address book when the
     * name is already known. Typing your own saved name puts you on it, the
     * same as "Add me".
     */
    public function store(BillRecipientRequest $request, Bill $bill): RedirectResponse
    {
        $recipient = $request->user()->recipients()->firstOrCreate(
            ['name' => $request->string('name')->toString()],
            [
                'email' => $request->string('email')->toString() ?: null,
                'phone' => $request->string('phone')->toString() ?: null,
            ],
        );

        $bill->recipients()->attach($recipient);

        return back();
    }

    /**
     * "Add me": the owner takes a share of their own bill, so it balances
     * without them leaving dishes unassigned to cover them.
     */
    public function storeSelf(Bill $bill, AddOwnerToBill $addOwnerToBill): RedirectResponse
    {
        Gate::authorize('update', $bill);

        $addOwnerToBill->handle($bill);

        return back();
    }

    /**
     * Take someone off a bill. They stay in the owner's address book — this is a
     * detach, not a delete.
     *
     * Their item assignments go with them: leaving those rows behind would
     * strand that cost, since nobody's share would include it any more and it
     * would quietly drop out of every request generated afterwards.
     */
    public function destroy(Bill $bill, string $recipient): RedirectResponse
    {
        Gate::authorize('update', $bill);

        $bill->recipients()->findOrFail($recipient);
        $bill->recipients()->detach($recipient);

        BillItemSplit::whereIn('bill_item_id', $bill->items()->select('id'))
            ->where('recipient_id', $recipient)
            ->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed from this bill.')]);

        return back();
    }
}
