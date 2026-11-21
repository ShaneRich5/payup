<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ScanReceipt;
use App\Actions\StoreReceiptUpload;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReceiptScanRequest;
use App\Http\Resources\ReceiptScanResource;
use App\Models\ReceiptUpload;
use Illuminate\Support\Facades\Gate;

class ReceiptScanController extends Controller
{
    /**
     * Keep the photo and read candidate items, tax, and tip off it, in cents.
     * Pass the returned `receipt_upload_id` when creating the bill to keep
     * the photo with it; unclaimed photos are deleted after a day.
     */
    public function store(ReceiptScanRequest $request, StoreReceiptUpload $storeReceiptUpload, ScanReceipt $scanReceipt): ReceiptScanResource
    {
        $upload = $storeReceiptUpload->handle($request->user(), $request->file('receipt'));

        return new ReceiptScanResource($scanReceipt->scan($upload->path), $upload);
    }

    /**
     * Read an uploaded photo again without sending it a second time.
     */
    public function rescan(ReceiptUpload $receiptUpload, ScanReceipt $scanReceipt): ReceiptScanResource
    {
        Gate::authorize('use', $receiptUpload);

        return new ReceiptScanResource($scanReceipt->scan($receiptUpload->path), $receiptUpload);
    }
}
