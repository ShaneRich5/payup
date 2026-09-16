<?php

namespace App\Http\Controllers;

use App\Actions\ExtractBillItemsFromReceipt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReceiptScanController extends Controller
{
    /**
     * Extract candidate line items from a photographed receipt. Returns
     * suggestions for the bill form to pre-fill — never persisted here.
     */
    public function store(Request $request, ExtractBillItemsFromReceipt $extractBillItemsFromReceipt): JsonResponse
    {
        $request->validate([
            'receipt' => ['required', 'image', 'max:10240'],
        ]);

        return response()->json([
            'items' => $extractBillItemsFromReceipt->handle($request->file('receipt')),
        ]);
    }
}
