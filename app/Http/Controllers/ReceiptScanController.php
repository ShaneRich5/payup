<?php

namespace App\Http\Controllers;

use App\Actions\ScanReceipt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReceiptScanController extends Controller
{
    /**
     * Extract candidate line items, tax, and tip from a photographed receipt.
     * Returns suggestions for the bill form to pre-fill — never persisted here.
     */
    public function store(Request $request, ScanReceipt $scanReceipt): JsonResponse
    {
        $request->validate([
            'receipt' => ['required', 'image', 'max:10240'],
        ]);

        return response()->json($scanReceipt->handle($request->file('receipt')));
    }
}
