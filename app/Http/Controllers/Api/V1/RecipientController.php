<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RecipientRequest;
use App\Http\Resources\RecipientResource;
use App\Models\Recipient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class RecipientController extends Controller
{
    /**
     * The current user's address book, with how many bills each person is on.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return RecipientResource::collection(
            $request->user()->recipients()->withCount('bills')->orderBy('name')->get()
        );
    }

    /**
     * Add someone to the address book without attaching them to a bill.
     */
    public function store(RecipientRequest $request): RecipientResource
    {
        $recipient = $request->user()->recipients()->create($request->safe()->only(['name', 'email', 'phone']));

        return new RecipientResource($recipient->loadCount('bills'));
    }

    public function show(Request $request, Recipient $recipient): RecipientResource
    {
        $this->authorizeOwnership($request, $recipient);

        return new RecipientResource($recipient->loadCount('bills'));
    }

    /**
     * A rename is live on every bill they're on — see Recipient in docs/data-model.md.
     */
    public function update(RecipientRequest $request, Recipient $recipient): RecipientResource
    {
        $this->authorizeOwnership($request, $recipient);

        $recipient->update($request->safe()->only(['name', 'email', 'phone']));

        return new RecipientResource($recipient->loadCount('bills'));
    }

    /**
     * Remove someone from the address book, detaching them from every bill.
     */
    public function destroy(Request $request, Recipient $recipient): Response
    {
        $this->authorizeOwnership($request, $recipient);

        $recipient->delete();

        return response()->noContent();
    }

    /**
     * Route model binding resolves any recipient by id; another user's is a
     * 404, so its existence isn't confirmed.
     */
    private function authorizeOwnership(Request $request, Recipient $recipient): void
    {
        abort_unless($recipient->owner_id === $request->user()->id, 404);
    }
}
