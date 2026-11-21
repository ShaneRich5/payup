<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\SendPaymentRequests;
use App\Http\Controllers\Controller;
use App\Http\Resources\BillPaymentRequestResource;
use App\Models\Bill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * The payment requests on one bill. Marking paid, cancelling and the rest of
 * a request's lifecycle live on their own endpoints.
 */
class BillPaymentRequestController extends Controller
{
    /**
     * Every request on the bill, cancelled ones included, so the app can show
     * the bill's history the way the web does.
     */
    public function index(Bill $bill): AnonymousResourceCollection
    {
        Gate::authorize('view', $bill);

        return BillPaymentRequestResource::collection(
            $bill->paymentRequests()->with('recipient', 'bill')->oldest('sent_at')->oldest('id')->get()
        );
    }

    /**
     * Send requests to everyone with assigned items and no live request —
     * the owner's own share never gets one. Allowed on a locked bill, since
     * it only fills gaps. Returns just the requests this call created, `201`
     * when there were any and `200` with an empty list when there was nobody
     * left to ask.
     */
    public function store(Bill $bill, SendPaymentRequests $sendPaymentRequests): JsonResponse
    {
        Gate::authorize('view', $bill);

        $sent = $sendPaymentRequests->handle($bill);
        $sent->each->load('recipient', 'bill');

        return BillPaymentRequestResource::collection($sent)
            ->response()
            ->setStatusCode($sent->isEmpty() ? 200 : 201);
    }
}
