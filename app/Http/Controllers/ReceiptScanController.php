<?php

namespace App\Http\Controllers;

use App\Actions\ScanReceipt;
use App\Actions\StoreReceiptUpload;
use App\Http\Requests\ReceiptScanRequest;
use App\Models\ReceiptUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ReceiptScanController extends Controller
{
    /**
     * Keep the photo and read candidate line items, tax, and tip off it, for
     * the bill form to pre-fill. Nothing here touches a bill: the photo waits
     * as a pending upload until the bill is saved with its id.
     */
    public function store(ReceiptScanRequest $request, StoreReceiptUpload $storeReceiptUpload, ScanReceipt $scanReceipt): JsonResponse
    {
        $upload = $storeReceiptUpload->handle($request->user(), $request->file('receipt'));

        return $this->scanResponse($upload, $scanReceipt);
    }

    /**
     * Read the same photo again, without uploading it a second time. The
     * result is a fresh suggestion; the form decides what to do with it.
     */
    public function rescan(ReceiptUpload $receiptUpload, ScanReceipt $scanReceipt): JsonResponse
    {
        Gate::authorize('use', $receiptUpload);

        return $this->scanResponse($receiptUpload, $scanReceipt);
    }

    private function scanResponse(ReceiptUpload $upload, ScanReceipt $scanReceipt): JsonResponse
    {
        return response()->json([
            ...$scanReceipt->formValues($scanReceipt->scan($upload->path)),
            'receipt_upload_id' => $upload->id,
        ]);
    }
}
