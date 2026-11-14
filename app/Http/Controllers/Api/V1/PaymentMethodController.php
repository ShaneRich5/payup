<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\AddPaymentMethod;
use App\Actions\UpdatePaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentMethodRequest;
use App\Http\Resources\PaymentMethodResource;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PaymentMethodController extends Controller
{
    /**
     * The current user's payment methods, in display order.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return PaymentMethodResource::collection($request->user()->paymentMethods);
    }

    /**
     * Add a payment method. The first one becomes the default automatically.
     */
    public function store(PaymentMethodRequest $request, AddPaymentMethod $addPaymentMethod): PaymentMethodResource
    {
        return new PaymentMethodResource($addPaymentMethod->handle(
            $request->user(),
            $request->provider(),
            $request->string('handle')->toString(),
            $request->validated('label'),
            $request->boolean('is_default'),
        ));
    }

    public function show(Request $request, PaymentMethod $paymentMethod): PaymentMethodResource
    {
        $this->authorizeOwnership($request, $paymentMethod);

        return new PaymentMethodResource($paymentMethod);
    }

    /**
     * Replace a payment method's details; `is_default: true` also promotes it.
     */
    public function update(PaymentMethodRequest $request, PaymentMethod $paymentMethod, UpdatePaymentMethod $updatePaymentMethod): PaymentMethodResource
    {
        $this->authorizeOwnership($request, $paymentMethod);

        return new PaymentMethodResource($updatePaymentMethod->handle(
            $paymentMethod,
            $request->provider(),
            $request->string('handle')->toString(),
            $request->validated('label'),
            $request->boolean('is_default'),
        ));
    }

    /**
     * Remove a payment method. Deleting the default does not promote another.
     */
    public function destroy(Request $request, PaymentMethod $paymentMethod): Response
    {
        $this->authorizeOwnership($request, $paymentMethod);

        $paymentMethod->delete();

        return response()->noContent();
    }

    private function authorizeOwnership(Request $request, PaymentMethod $paymentMethod): void
    {
        abort_unless($paymentMethod->user_id === $request->user()->id, 404);
    }
}
