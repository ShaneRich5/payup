<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PaymentMethodRequest;
use App\Models\PaymentMethod;
use App\PaymentProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentMethodController extends Controller
{
    /**
     * List the current user's payment methods.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('settings/payment-methods', [
            'paymentMethods' => $request->user()->paymentMethods->map(fn (PaymentMethod $method): array => [
                'id' => $method->id,
                'provider' => $method->provider->value,
                'provider_label' => $method->provider->label(),
                'handle' => $method->handle,
                'label' => $method->label,
                'is_default' => $method->is_default,
            ]),
            'providers' => collect(PaymentProvider::cases())->map(fn (PaymentProvider $provider): array => [
                'value' => $provider->value,
                'label' => $provider->label(),
            ]),
        ]);
    }

    /**
     * Add a payment method. The first one a user adds becomes their default,
     * since a payer needs at least one method to see on a shared bill.
     */
    public function store(PaymentMethodRequest $request): RedirectResponse
    {
        $isFirst = $request->user()->paymentMethods()->doesntExist();

        $method = $request->user()->paymentMethods()->create([
            ...$request->safe()->only(['provider', 'handle', 'label']),
            'position' => $request->user()->paymentMethods()->count(),
        ]);

        if ($isFirst || $request->boolean('is_default')) {
            $method->markAsDefault();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment method added.')]);

        return back();
    }

    /**
     * Update a payment method's details, or promote it to the default.
     */
    public function update(PaymentMethodRequest $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $this->authorizeOwnership($request, $paymentMethod);

        $paymentMethod->update($request->safe()->only(['provider', 'handle', 'label']));

        if ($request->boolean('is_default')) {
            $paymentMethod->markAsDefault();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment method updated.')]);

        return back();
    }

    /**
     * Remove a payment method. Does not promote another to default — a user
     * with no default is left to choose one explicitly rather than have the
     * app guess which of their remaining methods they'd prefer.
     */
    public function destroy(Request $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $this->authorizeOwnership($request, $paymentMethod);

        $paymentMethod->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment method removed.')]);

        return back();
    }

    /**
     * Route model binding resolves any payment method by id, so ownership has
     * to be checked explicitly rather than scoped into the query.
     */
    private function authorizeOwnership(Request $request, PaymentMethod $paymentMethod): void
    {
        abort_unless($paymentMethod->user_id === $request->user()->id, 404);
    }
}
