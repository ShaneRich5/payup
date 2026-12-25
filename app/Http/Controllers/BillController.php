<?php

namespace App\Http\Controllers;

use App\Actions\CreateBill;
use App\Actions\SendPaymentRequests;
use App\Actions\UpdateBill;
use App\BillModifierCalculationType;
use App\Concerns\FormatsPaymentRequests;
use App\Http\Requests\BillRequest;
use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillItemModifier;
use App\Models\BillModifier;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\PaymentProvider;
use App\PaymentRequestStatus;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BillController extends Controller
{
    use FormatsPaymentRequests;

    /**
     * List the bills the current user owns.
     */
    public function index(Request $request): Response
    {
        $bills = $request->user()->bills()
            ->withCount(['items', 'recipients'])
            ->latest('occurred_on')
            ->latest('id')
            ->get()
            ->map(fn (Bill $bill): array => [
                'id' => $bill->id,
                'title' => $bill->title,
                'occurred_on' => $bill->occurred_on->toDateString(),
                'currency' => $bill->currency,
                'item_count' => $bill->items_count,
                'recipient_count' => $bill->recipients_count,
                'total_cents' => $bill->total_cents,
            ]);

        $user = $request->user();

        return Inertia::render('bills/index', [
            'bills' => $bills,
            // The first-run checklist: each step is done once its data exists,
            // and the page hides the list once all three are.
            'onboarding' => [
                'has_payment_method' => $user->paymentMethods()->exists(),
                'has_recipient' => $user->recipients()->where('is_self', false)->exists(),
                'has_bill' => $bills->isNotEmpty(),
            ],
        ]);
    }

    /**
     * Show the form for entering a bill by hand.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('bills/create', [
            // The walkthrough starts by itself on someone's first bill only.
            'is_first_bill' => $request->user()->bills()->doesntExist(),
        ]);
    }

    /**
     * Store a hand-entered bill and its items.
     */
    public function store(BillRequest $request, CreateBill $createBill): RedirectResponse
    {
        $bill = $createBill->handle($request->user(), $request->billData(), $request->receiptUpload());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Bill created.')]);

        return to_route('bills.show', $bill);
    }

    /**
     * Show a single bill, its items, and who is splitting it.
     */
    public function show(Bill $bill, SendPaymentRequests $sendPaymentRequests): Response
    {
        Gate::authorize('view', $bill);

        $found = $bill->load('items.modifiers', 'items.splits', 'modifiers', 'recipients', 'paymentRequests.recipient', 'paymentRequests.events', 'paymentRequests.payments', 'paymentRequests.reminders');

        $found->paymentRequests->each->setRelation('bill', $found);

        $allocated = $found->items
            ->flatMap(fn (BillItem $item): EloquentCollection => $item->splits)
            ->groupBy('recipient_id')
            ->map(fn (Collection $splits): int => (int) $splits->sum('amount_cents'));

        $shares = $sendPaymentRequests->preview($found);

        $requestedRecipientIds = $found->paymentRequests
            ->reject(fn (PaymentRequest $paymentRequest): bool => $paymentRequest->status === PaymentRequestStatus::Cancelled)
            ->pluck('recipient_id');

        return Inertia::render('bills/show', [
            'is_first_bill' => $found->isOwnersOnlyBill(),
            'bill' => [
                'id' => $found->id,
                'title' => $found->title,
                'occurred_on' => $found->occurred_on->toDateString(),
                'currency' => $found->currency,
                'subtotal_cents' => $found->subtotal_cents,
                'pre_total_cents' => $found->preTotalCents(),
                'tax_cents' => $found->tax_cents,
                'tip_cents' => $found->tip_cents,
                'total_cents' => $found->total_cents,
                'is_locked' => $found->isLocked(),
                'receipt_url' => $this->receiptUrl($found),
                'owner_has_payment_methods' => $found->owner->paymentMethods()->exists(),
                'can_send_requests' => $found->recipients->contains(
                    fn (Recipient $recipient): bool => ! $recipient->is_self
                        && isset($shares[$recipient->id])
                        && ! $requestedRecipientIds->contains($recipient->id),
                ),
                'items' => $found->items->map(fn (BillItem $item): array => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price_cents' => $item->unit_price_cents,
                    'total_cents' => $item->total_cents,
                    'modifiers' => $item->modifiers->map(fn (BillItemModifier $modifier): array => [
                        'id' => $modifier->id,
                        'description' => $modifier->description,
                        'amount_cents' => $modifier->amount_cents,
                    ]),
                ]),
                'modifiers' => $found->modifiers->map(fn (BillModifier $modifier): array => [
                    'id' => $modifier->id,
                    'name' => $modifier->name,
                    'calculation_type' => $modifier->calculation_type->value,
                    'operation' => $modifier->operation->value,
                    'stage_applied_to' => $modifier->stage_applied_to->value,
                    'value' => $this->modifierValue($modifier),
                    'amount_cents' => $modifier->amount_cents,
                ]),
                'unassigned_cents' => $found->unassignedCents(),
                'recipients' => $found->recipients
                    ->sortByDesc('is_self')
                    ->values()
                    ->map(fn (Recipient $recipient): array => [
                        'id' => $recipient->id,
                        'name' => $recipient->name,
                        'is_self' => $recipient->is_self,
                        'is_reachable' => $recipient->isReachable(),
                        'allocated_cents' => $allocated->get($recipient->id, 0),
                        'share_cents' => $shares[$recipient->id] ?? 0,
                    ]),
                'payment_requests' => $found->paymentRequests->map(
                    fn (PaymentRequest $paymentRequest): array => $this->ownerPaymentRequestPayload($paymentRequest),
                ),
            ],
            'providers' => collect(PaymentProvider::cases())->map(fn (PaymentProvider $provider): array => [
                'value' => $provider->value,
                'label' => $provider->label(),
            ]),
        ]);
    }

    /**
     * Show the form for correcting an existing bill.
     */
    public function edit(Bill $bill): Response|RedirectResponse
    {
        Gate::authorize('view', $bill);

        $canUpdate = Gate::inspect('update', $bill);

        if ($canUpdate->denied()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $canUpdate->message()]);

            return to_route('bills.show', $bill);
        }

        $found = $bill->load('items.modifiers', 'modifiers');

        return Inertia::render('bills/edit', [
            'bill' => [
                'id' => $found->id,
                'title' => $found->title,
                'occurred_on' => $found->occurred_on->toDateString(),
                'tax' => $this->toDecimal($found->tax_cents),
                'tip' => $this->toDecimal($found->tip_cents),
                'receipt_url' => $this->receiptUrl($found),
                'items' => $found->items->map(fn (BillItem $item): array => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => (string) $item->quantity,
                    'unit_price' => $this->toDecimal($item->unit_price_cents),
                    'modifiers' => $item->modifiers->map(fn (BillItemModifier $modifier): array => [
                        'description' => $modifier->description,
                        'amount' => $this->toDecimal($modifier->amount_cents),
                    ]),
                ]),
                'modifiers' => $found->modifiers->map(fn (BillModifier $modifier): array => [
                    'name' => $modifier->name,
                    'calculation_type' => $modifier->calculation_type->value,
                    'operation' => $modifier->operation->value,
                    'stage_applied_to' => $modifier->stage_applied_to->value,
                    'value' => $this->modifierValue($modifier),
                ]),
            ],
        ]);
    }

    /**
     * Update a bill's details and items, keeping the splits of items that
     * survive the edit.
     */
    public function update(BillRequest $request, Bill $bill, UpdateBill $updateBill): RedirectResponse
    {
        $updateBill->handle($bill, $request->billData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Bill updated.')]);

        return to_route('bills.show', $bill);
    }

    /**
     * Where the owner's browser loads the receipt photo from, if the bill
     * has one. An authorized route, never a public file URL.
     */
    private function receiptUrl(Bill $bill): ?string
    {
        return $bill->receipt_path !== null ? route('bills.receipt.show', $bill) : null;
    }

    private function toDecimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * A modifier's stored value as the form and the receipt show it: a fixed
     * amount is money and keeps its two decimal places, while a percentage
     * drops the trailing zeros the decimal column pads it with.
     */
    private function modifierValue(BillModifier $modifier): string
    {
        if ($modifier->calculation_type === BillModifierCalculationType::Fixed) {
            return number_format((float) $modifier->value, 2, '.', '');
        }

        return rtrim(rtrim($modifier->value, '0'), '.');
    }
}
