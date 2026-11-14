<?php

namespace App\Http\Controllers;

use App\Actions\BuildPaymentRequestBreakdown;
use App\Actions\SendPaymentRequests;
use App\Concerns\FormatsPaymentMethods;
use App\Models\Bill;
use App\Models\PaymentRequest;
use App\PaymentProvider;
use App\PaymentRequestStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PaymentRequestController extends Controller
{
    use FormatsPaymentMethods;

    /**
     * Generate a request for every recipient on the bill who has items and no
     * live request yet — including anyone whose earlier request was cancelled.
     * Allowed on a locked bill, since it only fills gaps.
     */
    public function store(Bill $bill, SendPaymentRequests $sendPaymentRequests): RedirectResponse
    {
        Gate::authorize('view', $bill);

        $sent = $sendPaymentRequests->handle($bill);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $sent->isEmpty()
                ? __('Everyone with items on this bill already has a request.')
                : trans_choice('Sent :count payment request.|Sent :count payment requests.', $sent->count(), ['count' => $sent->count()]),
        ]);

        return back();
    }

    /**
     * The owner records that a request was paid, and however the recipient
     * said they paid. This is bookkeeping, not payment processing — see
     * docs/decisions.md.
     */
    public function markPaid(Request $request, PaymentRequest $paymentRequest): RedirectResponse
    {
        $this->authorizeOwnership($request, $paymentRequest);

        $request->validate([
            'payment_method' => ['nullable', Rule::enum(PaymentProvider::class)],
        ]);

        $method = $request->filled('payment_method')
            ? PaymentProvider::from($request->string('payment_method')->toString())
            : null;

        $paymentRequest->markPaid($method);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Marked as paid.')]);

        return back();
    }

    /**
     * Call off a request. The row stays, marked cancelled, rather than being
     * deleted — a bill's history should still show it existed.
     */
    public function cancel(Request $request, PaymentRequest $paymentRequest): RedirectResponse
    {
        $this->authorizeOwnership($request, $paymentRequest);

        $paymentRequest->cancel();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Request cancelled.')]);

        return back();
    }

    /**
     * The public page. No auth — opened by whoever the link was sent to.
     */
    public function show(string $token, BuildPaymentRequestBreakdown $buildBreakdown): Response
    {
        $paymentRequest = PaymentRequest::where('token', $token)
            ->with('bill', 'owner')
            ->firstOrFail();

        $paymentRequest->markViewed();

        return Inertia::render('payment-requests/show', [
            'billTitle' => $paymentRequest->bill->title,
            'ownerName' => $paymentRequest->owner->name,
            'amountCents' => $paymentRequest->amount_cents,
            'currency' => $paymentRequest->currency,
            'status' => $paymentRequest->status->value,
            'paymentMethods' => $this->paymentMethodPayload($paymentRequest->owner),
            'breakdown' => $paymentRequest->status === PaymentRequestStatus::Cancelled
                ? null
                : $buildBreakdown->handle($paymentRequest),
        ]);
    }

    /**
     * Route model binding resolves any payment request by id, so ownership has
     * to be checked explicitly rather than scoped into the query.
     */
    private function authorizeOwnership(Request $request, PaymentRequest $paymentRequest): void
    {
        abort_unless($paymentRequest->owner_id === $request->user()->id, 404);
    }
}
