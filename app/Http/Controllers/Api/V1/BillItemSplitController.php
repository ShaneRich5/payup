<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\AssignBillItem;
use App\BillItemSplitMode;
use App\Concerns\RespondsWithDetailedBill;
use App\Http\Controllers\Controller;
use App\Http\Requests\BillItemSplitRequest;
use App\Http\Resources\BillResource;
use App\Models\Bill;
use Illuminate\Support\Facades\Gate;

/**
 * Who one item is assigned to, and how it's divided: evenly, by shares, or by
 * exact amounts. Each call returns the updated bill, including its
 * `unassigned_cents` — what the owner is left covering.
 */
class BillItemSplitController extends Controller
{
    use RespondsWithDetailedBill;

    /**
     * Replace the item's split. The body is the same as the web's: `mode`
     * (`even`, `shares`, `amounts`), then `recipient_ids` for even or
     * `splits[]` for the other two.
     */
    public function update(BillItemSplitRequest $request, Bill $bill, string $item, AssignBillItem $assignBillItem): BillResource
    {
        $assignBillItem->handle($bill->items()->findOrFail($item), $request->mode(), $request->values());

        return $this->detailedBill($bill);
    }

    /**
     * Unassign the item, putting its whole cost back on the owner.
     */
    public function destroy(Bill $bill, string $item, AssignBillItem $assignBillItem): BillResource
    {
        Gate::authorize('update', $bill);

        $assignBillItem->handle($bill->items()->findOrFail($item), BillItemSplitMode::Even, []);

        return $this->detailedBill($bill);
    }
}
