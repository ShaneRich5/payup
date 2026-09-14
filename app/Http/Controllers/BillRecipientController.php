<?php

namespace App\Http\Controllers;

use App\Concerns\ResolvesOwnBill;
use App\Http\Requests\BillRecipientRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BillRecipientController extends Controller
{
    use ResolvesOwnBill;

    /**
     * Put someone on a bill, reusing them from the owner's address book when the
     * name is already known.
     */
    public function store(BillRecipientRequest $request, string $bill): RedirectResponse
    {
        $found = $this->findOwnBill($request, $bill);

        $recipient = $request->user()->recipients()->firstOrCreate(
            ['name' => $request->string('name')->toString()],
            [
                'email' => $request->string('email')->toString() ?: null,
                'phone' => $request->string('phone')->toString() ?: null,
            ],
        );

        $found->recipients()->attach($recipient);

        return back();
    }

    /**
     * Take someone off a bill. They stay in the owner's address book — this is a
     * detach, not a delete.
     */
    public function destroy(Request $request, string $bill, string $recipient): RedirectResponse
    {
        $found = $this->findOwnBill($request, $bill);

        $found->recipients()->findOrFail($recipient);
        $found->recipients()->detach($recipient);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed from this bill.')]);

        return back();
    }
}
