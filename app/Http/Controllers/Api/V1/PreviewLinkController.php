<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PreviewLinkRequest;
use App\Http\Resources\PreviewLinkResource;
use App\Models\PreviewLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PreviewLinkController extends Controller
{
    /**
     * The current user's live share links, newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return PreviewLinkResource::collection($request->user()->previewLinks);
    }

    /**
     * Mint a public link showing this amount and the owner's payment methods.
     * `amount` is dollars as entered, the same as the web form.
     */
    public function store(PreviewLinkRequest $request): PreviewLinkResource
    {
        $previewLink = $request->user()->previewLinks()->create([
            'amount_cents' => $request->amountCents(),
            'description' => $request->string('description')->toString() ?: null,
        ]);

        return new PreviewLinkResource($previewLink);
    }

    /**
     * Revoke a link: the public page 404s from the next request.
     */
    public function destroy(Request $request, PreviewLink $previewLink): Response
    {
        abort_unless($previewLink->user_id === $request->user()->id, 404);

        $previewLink->delete();

        return response()->noContent();
    }
}
