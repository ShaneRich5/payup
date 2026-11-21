<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    /**
     * Show which emails Payup sends the user.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/notifications', [
            'wantsRequestDigest' => $request->user()->wants_request_digest,
        ]);
    }

    /**
     * Turn the weekly "still unpaid" digest on or off.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'wants_request_digest' => ['required', 'boolean'],
        ]);

        $request->user()->forceFill(['wants_request_digest' => $validated['wants_request_digest']])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notification settings saved.')]);

        return to_route('notifications.edit');
    }
}
