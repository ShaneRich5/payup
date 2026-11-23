<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\PaymentProvider;
use Illuminate\Http\JsonResponse;

class PaymentProviderController extends Controller
{
    /**
     * The closed set of providers a payment method can use, for a picker.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => collect(PaymentProvider::cases())->map(fn (PaymentProvider $provider): array => [
                'value' => $provider->value,
                'label' => $provider->label(),
            ]),
        ]);
    }
}
