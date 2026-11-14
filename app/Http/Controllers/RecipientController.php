<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecipientRequest;
use App\Models\Recipient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RecipientController extends Controller
{
    /**
     * List the current user's address book, with how many bills each person
     * is currently on. The user's own entry isn't listed: it's managed by
     * "Add me" on a bill, not edited here like a friend's.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('recipients/index', [
            'recipients' => $request->user()->recipients()
                ->where('is_self', false)
                ->withCount('bills')
                ->orderBy('name')
                ->get()
                ->map(fn (Recipient $recipient): array => [
                    'id' => $recipient->id,
                    'name' => $recipient->name,
                    'email' => $recipient->email,
                    'phone' => $recipient->phone,
                    'bill_count' => $recipient->bills_count,
                ]),
        ]);
    }

    /**
     * Add someone to the address book directly, without attaching them to a
     * bill yet.
     */
    public function store(RecipientRequest $request): RedirectResponse
    {
        $request->user()->recipients()->create($request->safe()->only(['name', 'email', 'phone']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Person added.')]);

        return back();
    }

    /**
     * Update someone's details. Their display name on bills they're already on
     * is not retroactively changed — see Recipient in docs/data-model.md.
     */
    public function update(RecipientRequest $request, Recipient $recipient): RedirectResponse
    {
        $this->authorizeOwnership($request, $recipient);

        $recipient->update($request->safe()->only(['name', 'email', 'phone']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Person updated.')]);

        return back();
    }

    /**
     * Remove someone from the address book entirely. This detaches them from
     * every bill they're currently on (the bill_recipient pivot cascades) —
     * unlike BillRecipientController::destroy(), which only removes them from
     * one bill.
     */
    public function destroy(Request $request, Recipient $recipient): RedirectResponse
    {
        $this->authorizeOwnership($request, $recipient);

        $recipient->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Person removed.')]);

        return back();
    }

    /**
     * Route model binding resolves any recipient by id, so ownership has to be
     * checked explicitly rather than scoped into the query.
     */
    private function authorizeOwnership(Request $request, Recipient $recipient): void
    {
        abort_unless($recipient->owner_id === $request->user()->id, 404);
    }
}
