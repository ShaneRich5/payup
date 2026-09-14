<?php

namespace App\Http\Controllers;

use App\Actions\CreateBill;
use App\Actions\UpdateBill;
use App\Http\Requests\BillRequest;
use App\Models\Bill;
use App\Models\LineItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillController extends Controller
{
    /**
     * List the bills the current user organized.
     */
    public function index(Request $request): Response
    {
        $bills = $request->user()->bills()
            ->with('lineItems')
            ->latest('occurred_on')
            ->latest('id')
            ->get()
            ->map(fn (Bill $bill): array => [
                'id' => $bill->id,
                'merchant_name' => $bill->merchant_name,
                'occurred_on' => $bill->occurred_on->toDateString(),
                'currency' => $bill->currency,
                'item_count' => $bill->lineItems->count(),
                'subtotal_cents' => $bill->subtotalCents(),
            ]);

        return Inertia::render('bills/index', [
            'bills' => $bills,
        ]);
    }

    /**
     * Show the form for entering a bill by hand.
     */
    public function create(): Response
    {
        return Inertia::render('bills/create');
    }

    /**
     * Store a hand-entered bill and its line items.
     */
    public function store(BillRequest $request, CreateBill $createBill): RedirectResponse
    {
        $bill = $createBill->handle($request->user(), $request->billData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Bill created.')]);

        return to_route('bills.show', $bill);
    }

    /**
     * Show a single bill and its line items.
     */
    public function show(Request $request, int $bill): Response
    {
        $found = $this->findOwnBill($request, $bill);

        return Inertia::render('bills/show', [
            'bill' => [
                'id' => $found->id,
                'merchant_name' => $found->merchant_name,
                'occurred_on' => $found->occurred_on->toDateString(),
                'currency' => $found->currency,
                'subtotal_cents' => $found->subtotalCents(),
                'line_items' => $found->lineItems->map(fn (LineItem $lineItem): array => [
                    'id' => $lineItem->id,
                    'name' => $lineItem->name,
                    'quantity' => $lineItem->quantity,
                    'unit_price_cents' => $lineItem->unit_price_cents,
                    'total_cents' => $lineItem->totalCents(),
                ]),
            ],
        ]);
    }

    /**
     * Show the form for correcting an existing bill.
     */
    public function edit(Request $request, int $bill): Response
    {
        $found = $this->findOwnBill($request, $bill);

        return Inertia::render('bills/edit', [
            'bill' => [
                'id' => $found->id,
                'merchant_name' => $found->merchant_name,
                'occurred_on' => $found->occurred_on->toDateString(),
                'line_items' => $found->lineItems->map(fn (LineItem $lineItem): array => [
                    'name' => $lineItem->name,
                    'quantity' => (string) $lineItem->quantity,
                    'unit_price' => number_format($lineItem->unit_price_cents / 100, 2, '.', ''),
                ]),
            ],
        ]);
    }

    /**
     * Replace a bill's details and line items.
     */
    public function update(BillRequest $request, int $bill, UpdateBill $updateBill): RedirectResponse
    {
        $found = $this->findOwnBill($request, $bill);

        $updateBill->handle($found, $request->billData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Bill updated.')]);

        return to_route('bills.show', $found);
    }

    /**
     * Resolve a bill through the current user's own bills, so a bill belonging to
     * anyone else is indistinguishable from one that does not exist.
     *
     * Move this to a policy once bills become visible to their participants and
     * "may view" stops meaning "organized it".
     */
    private function findOwnBill(Request $request, int $id): Bill
    {
        return $request->user()->bills()->with('lineItems')->findOrFail($id);
    }
}
