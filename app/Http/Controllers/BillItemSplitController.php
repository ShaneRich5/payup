<?php

namespace App\Http\Controllers;

use App\Actions\AssignBillItem;
use App\Http\Requests\BillItemSplitRequest;
use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillItemSplit;
use App\Models\Recipient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BillItemSplitController extends Controller
{
    /**
     * The allocation view: pick a person, then tap the items that are theirs.
     * Kept separate from the bill page so entering a bill and dividing it up
     * stay two distinct jobs.
     */
    public function index(Bill $bill): Response
    {
        Gate::authorize('view', $bill);

        $found = $bill->load('items.splits', 'recipients', 'paymentRequests');

        return Inertia::render('bills/splits', [
            'is_first_bill' => $found->isOwnersOnlyBill(),
            'bill' => [
                'id' => $found->id,
                'title' => $found->title,
                'currency' => $found->currency,
                'subtotal_cents' => $found->subtotal_cents,
                'total_cents' => $found->total_cents,
                'is_locked' => $found->isLocked(),
                'items' => $found->items->map(fn (BillItem $item): array => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'total_cents' => $item->total_cents,
                    'splits' => $item->splits->map(fn (BillItemSplit $split): array => [
                        'recipient_id' => $split->recipient_id,
                        'amount_cents' => $split->amount_cents,
                        'shares' => $split->shares,
                    ]),
                ]),
                'recipients' => $found->recipients->map(fn (Recipient $recipient): array => [
                    'id' => $recipient->id,
                    'name' => $recipient->name,
                    'is_self' => $recipient->is_self,
                ]),
            ],
        ]);
    }

    /**
     * Replace who one item is assigned to and how it's divided — evenly (one
     * tap per person), by shares, or by exact amounts. The division itself is
     * AssignBillItem's job, so the API can make the same call.
     */
    public function update(BillItemSplitRequest $request, Bill $bill, string $item, AssignBillItem $assignBillItem): RedirectResponse
    {
        $billItem = $bill->items()->findOrFail($item);

        $assignBillItem->handle($billItem, $request->mode(), $request->values());

        return back();
    }
}
