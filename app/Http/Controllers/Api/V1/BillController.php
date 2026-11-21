<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateBill;
use App\Actions\UpdateBill;
use App\Concerns\RespondsWithDetailedBill;
use App\Http\Controllers\Controller;
use App\Http\Requests\BillRequest;
use App\Http\Resources\BillResource;
use App\Models\Bill;
use App\PaymentRequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Bills for the mobile app. Money goes in as dollars, mirroring the web form
 * (`unit_price`, `tax`, `tip`), and comes out as integer cents. Editing goes
 * through BillPolicy, so a locked bill is a 403 with `code: bill_locked`.
 */
class BillController extends Controller
{
    use RespondsWithDetailedBill;

    /**
     * The current user's bills, newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $bills = $request->user()->bills()
            ->withCount(['items', 'recipients'])
            ->withExists(['paymentRequests as has_live_requests' => fn (Builder $query) => $query->where('status', '!=', PaymentRequestStatus::Cancelled)])
            ->latest('occurred_on')
            ->latest('id')
            ->get();

        return BillResource::collection($bills);
    }

    public function store(BillRequest $request, CreateBill $createBill): JsonResponse
    {
        $bill = $createBill->handle($request->user(), $request->billData());

        return $this->detailedBill($bill)->response()->setStatusCode(201);
    }

    public function show(Bill $bill): BillResource
    {
        Gate::authorize('view', $bill);

        return $this->detailedBill($bill);
    }

    /**
     * Replace the bill's details, items and modifiers wholesale — the same
     * as the web form. Item ids change, and their splits are cleared.
     */
    public function update(BillRequest $request, Bill $bill, UpdateBill $updateBill): BillResource
    {
        $updateBill->handle($bill, $request->billData());

        return $this->detailedBill($bill->refresh());
    }
}
