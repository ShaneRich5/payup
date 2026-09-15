<?php

namespace App\Http\Controllers;

use App\Concerns\FormatsPaymentMethods;
use App\Http\Requests\PreviewLinkRequest;
use App\Models\PreviewLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PreviewLinkController extends Controller
{
    use FormatsPaymentMethods;

    /**
     * Snapshot the amount and description currently shown on the private
     * preview into a shareable, unauthenticated link.
     */
    public function store(PreviewLinkRequest $request): RedirectResponse
    {
        $request->user()->previewLinks()->create([
            'amount_cents' => $request->amountCents(),
            'description' => $request->string('description')->toString() ?: null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Share link created.')]);

        return back();
    }

    /**
     * Revoke a share link. The public page for its token 404s immediately
     * afterward — deleting the row is the only kill switch, there is no
     * separate "cancelled" state to track.
     */
    public function destroy(Request $request, PreviewLink $previewLink): RedirectResponse
    {
        abort_unless($previewLink->user_id === $request->user()->id, 404);

        $previewLink->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Share link removed.')]);

        return back();
    }

    /**
     * The public page. No auth, no session — opened by whoever was sent the
     * link. Shows only the amount, description, and the owner's payment
     * methods; nothing about the owner's account, bills, or other links.
     */
    public function show(string $token): Response
    {
        $previewLink = PreviewLink::where('token', $token)->firstOrFail();

        return Inertia::render('preview/show', [
            'amount_cents' => $previewLink->amount_cents,
            'description' => $previewLink->description,
            'owner_name' => $previewLink->user->name,
            'paymentMethods' => $this->paymentMethodPayload($previewLink->user),
        ]);
    }
}
