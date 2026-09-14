<?php

namespace App\Http\Controllers;

use App\Concerns\ResolvesOwnBill;
use App\Http\Requests\ParticipantRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ParticipantController extends Controller
{
    use ResolvesOwnBill;

    /**
     * Add someone to a bill. Participants are name-only guests for now; the
     * organizer is the one participant linked to an account.
     */
    public function store(ParticipantRequest $request, string $bill): RedirectResponse
    {
        $found = $this->findOwnBill($request, $bill);

        $found->participants()->create([
            'display_name' => $request->string('display_name')->toString(),
        ]);

        return back();
    }

    /**
     * Remove someone from a bill.
     */
    public function destroy(Request $request, string $bill, string $participant): RedirectResponse
    {
        $found = $this->findOwnBill($request, $bill);

        $found->participants()->findOrFail($participant)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Participant removed.')]);

        return back();
    }
}
