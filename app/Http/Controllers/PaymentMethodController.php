<?php

namespace App\Http\Controllers;

use App\Actions\AddPaymentMethod;
use App\Actions\UpdatePaymentMethod;
use App\Concerns\FormatsPaymentMethods;
use App\Http\Requests\PaymentMethodRequest;
use App\Models\PaymentMethod;
use App\Models\PreviewLink;
use App\PaymentProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentMethodController extends Controller
{
    use FormatsPaymentMethods;

    /**
     * List the current user's payment methods.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('payment-methods/index', [
            'paymentMethods' => $this->paymentMethodPayload($request->user()),
            'providers' => collect(PaymentProvider::cases())->map(fn (PaymentProvider $provider): array => [
                'value' => $provider->value,
                'label' => $provider->label(),
            ]),
        ]);
    }

    /**
     * A private preview of what a recipient sees on a payment request: the
     * owner's payment methods, laid out the way the eventual public page
     * ([issue #25](https://github.com/ShaneRich5/payup/issues/25)) will show
     * them. Amount and description are placeholders the owner can edit
     * client-side. Sharing this preview is a separate, explicit action — see
     * PreviewLinkController.
     */
    public function preview(Request $request): Response
    {
        return Inertia::render('payment-methods/preview', [
            'paymentMethods' => $this->paymentMethodPayload($request->user()),
            'shareLinks' => $request->user()->previewLinks->map(fn (PreviewLink $link): array => [
                'id' => $link->id,
                'url' => route('preview.show', $link->token),
                'amount_cents' => $link->amount_cents,
                'description' => $link->description,
                'created_at' => $link->created_at?->diffForHumans(),
            ]),
        ]);
    }

    /**
     * Add a payment method. The first one a user adds becomes their default,
     * since a payer needs at least one method to see on a shared bill.
     */
    public function store(PaymentMethodRequest $request, AddPaymentMethod $addPaymentMethod): RedirectResponse
    {
        $addPaymentMethod->handle(
            $request->user(),
            $request->provider(),
            $request->string('handle')->toString(),
            $request->validated('label'),
            $request->boolean('is_default'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment method added.')]);

        return back();
    }

    /**
     * Update a payment method's details, or promote it to the default.
     */
    public function update(PaymentMethodRequest $request, PaymentMethod $paymentMethod, UpdatePaymentMethod $updatePaymentMethod): RedirectResponse
    {
        $this->authorizeOwnership($request, $paymentMethod);

        $updatePaymentMethod->handle(
            $paymentMethod,
            $request->provider(),
            $request->string('handle')->toString(),
            $request->validated('label'),
            $request->boolean('is_default'),
        );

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
