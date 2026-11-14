<?php

namespace App\Http\Controllers;

use App\Actions\ScanReceipt;
use App\Http\Requests\ReceiptScanRequest;
use Illuminate\Http\JsonResponse;

class ReceiptScanController extends Controller
{
    /**
     * Extract candidate line items, tax, and tip from a photographed receipt.
     * Returns suggestions for the bill form to pre-fill — never persisted here.
     */
    public function store(ReceiptScanRequest $request, ScanReceipt $scanReceipt): JsonResponse
    {
        return response()->json($scanReceipt->handle($request->file('receipt')));
    }
}
