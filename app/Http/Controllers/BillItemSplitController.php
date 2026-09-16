<?php

namespace App\Http\Controllers;

use App\Actions\AllocateBillTotal;
use App\Concerns\ResolvesOwnBill;
use App\Models\BillItem;
use App\Models\BillItemSplit;
use App\Models\Recipient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BillItemSplitController extends Controller
{
    use ResolvesOwnBill;

    /**
     * The allocation view: pick a person, then tap the items that are theirs.
     * Kept separate from the bill page so entering a bill and dividing it up
     * stay two distinct jobs.
     */
    public function index(Request $request, string $bill): Response
    {
        $found = $this->findOwnBill($request, $bill)->load('items.splits', 'recipients');

        return Inertia::render('bills/splits', [
            'bill' => [
                'id' => $found->id,
                'title' => $found->title,
                'currency' => $found->currency,
                'subtotal_cents' => $found->subtotal_cents,
                'total_cents' => $found->total_cents,
                'items' => $found->items->map(fn (BillItem $item): array => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'total_cents' => $item->total_cents,
                    'splits' => $item->splits->map(fn (BillItemSplit $split): array => [
                        'recipient_id' => $split->recipient_id,
                        'amount_cents' => $split->amount_cents,
                    ]),
                ]),
                'recipients' => $found->recipients->map(fn (Recipient $recipient): array => [
                    'id' => $recipient->id,
                    'name' => $recipient->name,
                ]),
            ],
        ]);
    }

    /**
     * Replace who one item is assigned to. The item's total is divided equally
     * between them, resolved to cents once here rather than on every read —
     * see docs/split-math.md.
     *
     * An empty list is valid: it unassigns the item, putting its cost back on
     * the owner.
     */
    public function update(Request $request, string $bill, string $item, AllocateBillTotal $allocator): RedirectResponse
    {
        $found = $this->findOwnBill($request, $bill);
        $billItem = $found->items()->findOrFail($item);

        $request->validate([
            'recipient_ids' => ['present', 'array'],
            'recipient_ids.*' => ['string', 'distinct', Rule::in($found->recipients()->pluck('id'))],
        ]);

        /** @var array<int, string> $recipientIds */
        $recipientIds = $request->input('recipient_ids');

        DB::transaction(function () use ($billItem, $recipientIds, $allocator): void {
            $billItem->splits()->delete();

            if ($recipientIds === []) {
                return;
            }

            $shares = $allocator->allocate($billItem->total_cents, array_fill_keys($recipientIds, 1));

            $billItem->splits()->createMany(
                collect($shares)
                    ->map(fn (int $amountCents, string $recipientId): array => [
                        'recipient_id' => $recipientId,
                        'amount_cents' => $amountCents,
                    ])
                    ->values()
                    ->all(),
            );
        });

        return back();
    }
}
