<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CancelPaymentRequest;
use App\Actions\DismissPaymentReport;
use App\Actions\MarkPaymentRequestPaid;
use App\Actions\SendPaymentRequestReminder;
use App\Http\Controllers\Controller;
use App\Http\Requests\MarkPaymentRequestPaidRequest;
use App\Http\Resources\PaymentRequestResource;
use App\Models\PaymentRequest;
use App\PaymentRequestReminderChannel;
use App\PaymentRequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * The owner's payment requests across bills, and everything they do to one
 * after it's sent: record payments, settle or dismiss a payer's "I've paid",
 * remind, cancel. Sending requests lives with the bill endpoints. Calls the
 * same actions as the web.
 */
class PaymentRequestController extends Controller
{
    private const array RELATIONS = ['bill', 'recipient', 'events', 'payments', 'reminders'];

    /**
     * Newest first; `filter` is outstanding (default), settled or all, and
     * `recipient` narrows to one person. No per-person totals, by design.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'filter' => ['nullable', Rule::in(['outstanding', 'settled', 'all'])],
            'recipient' => ['nullable', 'ulid'],
        ]);

        $filter = $validated['filter'] ?? 'outstanding';

        $requests = PaymentRequest::query()
            ->whereBelongsTo($request->user(), 'owner')
            ->when($filter === 'outstanding', fn (Builder $query) => $query->whereIn('status', PaymentRequestStatus::outstanding()))
            ->when($filter === 'settled', fn (Builder $query) => $query->whereNotIn('status', PaymentRequestStatus::outstanding()))
            ->when($validated['recipient'] ?? null, fn (Builder $query, string $recipientId) => $query->where('recipient_id', $recipientId))
            ->with(self::RELATIONS)
            ->latest('sent_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return PaymentRequestResource::collection($requests);
    }

    public function show(Request $request, PaymentRequest $paymentRequest): PaymentRequestResource
    {
        $this->authorizeOwnership($request, $paymentRequest);

        return new PaymentRequestResource($paymentRequest->load(self::RELATIONS));
    }

    /**
     * Record money received: `amount` (dollars) for part of it, or leave it
     * out to settle whatever is still owed. Also how a payer's "I've paid"
     * report is confirmed.
     */
    public function markPaid(MarkPaymentRequestPaidRequest $request, PaymentRequest $paymentRequest, MarkPaymentRequestPaid $markPaymentRequestPaid): PaymentRequestResource
    {
        $this->authorizeOwnership($request, $paymentRequest);

        $markPaymentRequestPaid->handle($paymentRequest, $request->paymentMethod(), $request->amountCents());

        return new PaymentRequestResource($paymentRequest->refresh()->load(self::RELATIONS));
    }

    /**
     * The owner hasn't received what the payer said they sent.
     */
    public function dismissReport(Request $request, PaymentRequest $paymentRequest, DismissPaymentReport $dismissPaymentReport): PaymentRequestResource
    {
        $this->authorizeOwnership($request, $paymentRequest);

        $dismissPaymentReport->handle($paymentRequest);

        return new PaymentRequestResource($paymentRequest->refresh()->load(self::RELATIONS));
    }

    /**
     * `channel` is `email` (Payup emails the payer, once a day at most) or
     * `manual` (the app shared the reminder message itself).
     */
    public function remind(Request $request, PaymentRequest $paymentRequest, SendPaymentRequestReminder $sendPaymentRequestReminder): PaymentRequestResource
    {
        $this->authorizeOwnership($request, $paymentRequest);

        $validated = $request->validate([
            'channel' => ['required', Rule::in([PaymentRequestReminderChannel::Email->value, PaymentRequestReminderChannel::Manual->value])],
        ]);

        $sendPaymentRequestReminder->handle($paymentRequest, PaymentRequestReminderChannel::from($validated['channel']));

        return new PaymentRequestResource($paymentRequest->refresh()->load(self::RELATIONS));
    }

    public function cancel(Request $request, PaymentRequest $paymentRequest, CancelPaymentRequest $cancelPaymentRequest): PaymentRequestResource
    {
        $this->authorizeOwnership($request, $paymentRequest);

        $cancelPaymentRequest->handle($paymentRequest);

        return new PaymentRequestResource($paymentRequest->refresh()->load(self::RELATIONS));
    }

    private function authorizeOwnership(Request $request, PaymentRequest $paymentRequest): void
    {
        abort_unless($paymentRequest->owner_id === $request->user()->id, 404);
    }
}
