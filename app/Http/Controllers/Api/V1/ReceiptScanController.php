<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ScanReceipt;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReceiptScanRequest;
use App\Http\Resources\ReceiptScanResource;

class ReceiptScanController extends Controller
{
    /**
     * Read candidate items, tax, and tip off a receipt photo, in cents.
     * Suggestions only; nothing is saved.
     */
    public function store(ReceiptScanRequest $request, ScanReceipt $scanReceipt): ReceiptScanResource
    {
        return new ReceiptScanResource($scanReceipt->scan($request->file('receipt')));
    }
}
