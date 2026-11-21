<?php

namespace App\Http\Controllers;

use App\Actions\CancelPaymentRequest;
use App\Actions\DismissPaymentReport;
use App\Actions\MarkPaymentRequestPaid;
use App\Actions\RecordPaymentRequestView;
use App\Actions\ReportPaymentRequestPaid;
use App\Actions\SendPaymentRequestReminder;
use App\Actions\SendPaymentRequests;
use App\BillModifierOperation;
use App\Concerns\FormatsPaymentMethods;
use App\Concerns\FormatsPaymentRequests;
use App\Http\Requests\MarkPaymentRequestPaidRequest;
use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillModifier;
use App\Models\PaymentMethod;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use App\PaymentProvider;
use App\PaymentRequestReminderChannel;
use App\PaymentRequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PaymentRequestController extends Controller
{
    use FormatsPaymentMethods, FormatsPaymentRequests;

    /**
     * Every request the owner has sent, across all their bills, newest first.
     *
     * Totals are per status, never per person: filtering by someone and
     * adding up what they owe across bills would be the running balance
     * Payup deliberately doesn't keep (docs/decisions.md), so totals are
     * left out whenever a person filter is applied.
     */
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'filter' => ['nullable', Rule::in(['outstanding', 'settled', 'all'])],
            'recipient' => ['nullable', 'ulid'],
        ]);

        $filter = $validated['filter'] ?? 'outstanding';
        $recipientId = $validated['recipient'] ?? null;
        $owner = $request->user();

        $requests = PaymentRequest::query()
            ->whereBelongsTo($owner, 'owner')
            ->when($filter === 'outstanding', fn (Builder $query) => $query->whereIn('status', PaymentRequestStatus::outstanding()))
            ->when($filter === 'settled', fn (Builder $query) => $query->whereNotIn('status', PaymentRequestStatus::outstanding()))
            ->when($recipientId, fn (Builder $query) => $query->where('recipient_id', $recipientId))
            ->with('bill', 'recipient', 'events', 'payments', 'reminders')
            ->latest('sent_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('payment-requests/index', [
            'filter' => $filter,
            'recipientId' => $recipientId,
            'requests' => $requests->through(fn (PaymentRequest $paymentRequest): array => [
                ...$this->ownerPaymentRequestPayload($paymentRequest),
                'currency' => $paymentRequest->currency,
                'bill' => [
                    'id' => $paymentRequest->bill->id,
                    'title' => $paymentRequest->bill->title,
                    'occurred_on' => $paymentRequest->bill->occurred_on->toDateString(),
                ],
            ]),
            'people' => $owner->recipients()
                ->whereHas('paymentRequests')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Recipient $recipient): array => ['id' => $recipient->id, 'name' => $recipient->name]),
            'totals' => $recipientId === null ? $this->statusTotals($owner) : null,
            'providers' => collect(PaymentProvider::cases())->map(fn (PaymentProvider $provider): array => [
                'value' => $provider->value,
                'label' => $provider->label(),
            ]),
        ]);
    }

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
    public function markPaid(MarkPaymentRequestPaidRequest $request, PaymentRequest $paymentRequest, MarkPaymentRequestPaid $markPaymentRequestPaid): RedirectResponse
    {
        $this->authorizeOwnership($request, $paymentRequest);

        $markPaymentRequestPaid->handle($paymentRequest, $request->paymentMethod(), $request->amountCents());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $paymentRequest->status === PaymentRequestStatus::Paid ? __('Marked as paid.') : __('Payment recorded.'),
        ]);

        return back();
    }

    /**
     * Call off a request. The row stays, marked cancelled, rather than being
     * deleted — a bill's history should still show it existed.
     */
    public function cancel(Request $request, PaymentRequest $paymentRequest, CancelPaymentRequest $cancelPaymentRequest): RedirectResponse
    {
        $this->authorizeOwnership($request, $paymentRequest);

        try {
            $cancelPaymentRequest->handle($paymentRequest);
        } catch (ValidationException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => collect($exception->errors())->flatten()->first()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Request cancelled.')]);

        return back();
    }

    /**
     * Nudge the payer: email them their link, or record that the owner copied
     * a reminder to send themselves.
     */
    public function remind(Request $request, PaymentRequest $paymentRequest, SendPaymentRequestReminder $sendPaymentRequestReminder): RedirectResponse
    {
        $this->authorizeOwnership($request, $paymentRequest);

        $validated = $request->validate([
            'channel' => ['required', Rule::in([PaymentRequestReminderChannel::Email->value, PaymentRequestReminderChannel::Manual->value])],
        ]);

        $channel = PaymentRequestReminderChannel::from($validated['channel']);

        try {
            $sendPaymentRequestReminder->handle($paymentRequest, $channel);
        } catch (ValidationException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => collect($exception->errors())->flatten()->first()]);

            return back();
        }

        if ($channel === PaymentRequestReminderChannel::Email) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Reminder emailed to :name.', ['name' => $paymentRequest->recipient->name])]);
        }

        return back();
    }

    /**
     * The owner hasn't received what the payer said they sent.
     */
    public function dismissReport(Request $request, PaymentRequest $paymentRequest, DismissPaymentReport $dismissPaymentReport): RedirectResponse
    {
        $this->authorizeOwnership($request, $paymentRequest);

        $dismissPaymentReport->handle($paymentRequest);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Marked as not paid yet.')]);

        return back();
    }

    /**
     * The payer says they've paid. Public, like the page it's on: the link is
     * the only protection, which is why this can never mark a request paid on
     * its own — see ReportPaymentRequestPaid.
     */
    public function reportPaid(Request $request, string $token, ReportPaymentRequestPaid $reportPaymentRequestPaid): RedirectResponse
    {
        $paymentRequest = PaymentRequest::where('token', $token)->with('owner.paymentMethods')->firstOrFail();

        $acceptedProviders = $paymentRequest->owner->paymentMethods
            ->map(fn (PaymentMethod $method): string => $method->provider->value)
            ->unique()
            ->values()
            ->all();

        $request->validate([
            'payment_method' => ['nullable', Rule::enum(PaymentProvider::class), Rule::in($acceptedProviders)],
        ]);

        $method = $request->filled('payment_method')
            ? PaymentProvider::from($request->string('payment_method')->toString())
            : null;

        $reportPaymentRequestPaid->handle($paymentRequest, $method, $request->ip(), $request->userAgent());

        return back();
    }

    /**
     * The public page. No auth — opened by whoever the link was sent to.
     */
    public function show(Request $request, string $token, RecordPaymentRequestView $recordPaymentRequestView): Response
    {
        $paymentRequest = PaymentRequest::where('token', $token)
            ->with('bill', 'owner')
            ->firstOrFail();

        $recordPaymentRequestView->handle($paymentRequest, $request->ip(), $request->userAgent());

        return Inertia::render('payment-requests/show', [
            'token' => $paymentRequest->token,
            'billTitle' => $paymentRequest->bill->title,
            'ownerName' => $paymentRequest->owner->name,
            'amountCents' => $paymentRequest->amount_cents,
            'paidCents' => $paymentRequest->paidCents(),
            'currency' => $paymentRequest->currency,
            'status' => $paymentRequest->status->value,
            'reportedPaymentMethod' => $paymentRequest->reported_payment_method?->label(),
            // Handles only go to someone who still has something to pay: once a
            // request is settled or called off, its link stops publishing them.
            'paymentMethods' => $paymentRequest->status->isOutstanding()
                ? $this->paymentMethodPayload($paymentRequest->owner)
                : [],
            'breakdown' => $paymentRequest->status === PaymentRequestStatus::Cancelled
                ? null
                : $this->breakdownPayload($paymentRequest),
        ]);
    }

    /**
     * What this one recipient is paying for: their own items and the slice of
     * tax, tip and fees on top. Only this recipient's splits are loaded, so
     * nothing about anyone else on the bill — names or amounts — leaves the
     * server. The extras are whatever the frozen request amount holds beyond
     * the items, so the breakdown always adds up to the amount asked for.
     *
     * @return array{items: list<array{description: string, amount_cents: int, is_shared: bool}>, extras: array{amount_cents: int, label: string}|null}
     */
    private function breakdownPayload(PaymentRequest $paymentRequest): array
    {
        $recipientId = $paymentRequest->recipient_id;
        $bill = $paymentRequest->bill;

        $items = array_values($bill->items()
            ->whereHas('splits', fn (Builder $query) => $query->where('recipient_id', $recipientId))
            ->with(['splits' => fn (Relation $query) => $query->where('recipient_id', $recipientId)])
            ->orderBy('id')
            ->get()
            ->map(function (BillItem $item): array {
                $amountCents = (int) $item->splits->sum('amount_cents');

                return [
                    'description' => $item->description,
                    'amount_cents' => $amountCents,
                    'is_shared' => $amountCents < $item->total_cents,
                ];
            })
            ->all());

        $extrasCents = $paymentRequest->amount_cents - array_sum(array_column($items, 'amount_cents'));

        return [
            'items' => $items,
            'extras' => $extrasCents === 0 ? null : [
                'amount_cents' => $extrasCents,
                'label' => $this->extrasLabel($bill),
            ],
        ];
    }

    /**
     * Names the bill-level charges a payer's extras are made of — "Tax, tip &
     * fees", "Tax & tip", "Discounts" — from what is actually on the bill.
     */
    private function extrasLabel(Bill $bill): string
    {
        $modifiers = $bill->modifiers()->where('amount_cents', '!=', 0)->get();

        $parts = collect([
            'tax' => $bill->tax_cents !== 0,
            'tip' => $bill->tip_cents !== 0,
            'fees' => $modifiers->contains(fn (BillModifier $modifier): bool => $modifier->operation === BillModifierOperation::Add),
            'discounts' => $modifiers->contains(fn (BillModifier $modifier): bool => $modifier->operation === BillModifierOperation::Subtract),
        ])->filter()->keys();

        if ($parts->isEmpty()) {
            return __('Adjustments');
        }

        $label = $parts->count() === 1
            ? (string) $parts->first()
            : $parts->slice(0, -1)->join(', ').' & '.$parts->last();

        return ucfirst($label);
    }

    /**
     * How many of the owner's requests sit in each status, and the money
     * still out versus received — across everyone, never broken down by
     * person.
     *
     * @return array{outstanding_count: int, outstanding_cents: int, received_cents: int, by_status: array<string, int>}
     */
    private function statusTotals(User $owner): array
    {
        $requests = PaymentRequest::query()
            ->whereBelongsTo($owner, 'owner')
            ->where('status', '!=', PaymentRequestStatus::Cancelled)
            ->withSum('payments', 'amount_cents')
            ->get(['id', 'status', 'amount_cents']);

        $outstanding = $requests->filter(fn (PaymentRequest $paymentRequest): bool => $paymentRequest->status->isOutstanding());

        return [
            'outstanding_count' => $outstanding->count(),
            'outstanding_cents' => (int) $outstanding->sum(fn (PaymentRequest $paymentRequest): int => $paymentRequest->amount_cents - (int) $paymentRequest->getAttribute('payments_sum_amount_cents')),
            'received_cents' => (int) $requests->sum(fn (PaymentRequest $paymentRequest): int => $paymentRequest->status === PaymentRequestStatus::Paid
                ? $paymentRequest->amount_cents
                : (int) $paymentRequest->getAttribute('payments_sum_amount_cents')),
            'by_status' => $requests->countBy(fn (PaymentRequest $paymentRequest): string => $paymentRequest->status->value)->all(),
        ];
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
