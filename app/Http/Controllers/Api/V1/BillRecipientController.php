<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\AddOwnerToBill;
use App\Actions\AddRecipientToBill;
use App\Actions\RemoveRecipientFromBill;
use App\Concerns\RespondsWithDetailedBill;
use App\Http\Controllers\Controller;
use App\Http\Requests\BillRecipientRequest;
use App\Http\Resources\BillResource;
use App\Models\Bill;
use Illuminate\Support\Facades\Gate;

/**
 * Who is splitting a bill. Each call returns the updated bill, so the app
 * can redraw shares and the unassigned remainder without a second request.
 */
class BillRecipientController extends Controller
{
    use RespondsWithDetailedBill;

    /**
     * Put someone on the bill by name, reusing them from the address book
     * when the name is already known.
     */
    public function store(BillRecipientRequest $request, Bill $bill, AddRecipientToBill $addRecipientToBill): BillResource
    {
        $addRecipientToBill->handle($bill, $request->recipientDetails());

        return $this->detailedBill($bill);
    }

    /**
     * "Add me": the owner takes a share of their own bill. Their share counts
     * towards the split, but they are never sent a request.
     */
    public function storeSelf(Bill $bill, AddOwnerToBill $addOwnerToBill): BillResource
    {
        Gate::authorize('update', $bill);

        $addOwnerToBill->handle($bill);

        return $this->detailedBill($bill);
    }

    /**
     * Take someone off the bill, and their item assignments with them. They
     * stay in the address book.
     */
    public function destroy(Bill $bill, string $recipient, RemoveRecipientFromBill $removeRecipientFromBill): BillResource
    {
        Gate::authorize('update', $bill);

        $removeRecipientFromBill->handle($bill, $bill->recipients()->findOrFail($recipient));

        return $this->detailedBill($bill);
    }
}
