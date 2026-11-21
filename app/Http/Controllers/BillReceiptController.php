<?php

namespace App\Http\Controllers;

use App\Actions\ScanReceipt;
use App\Models\Bill;
use App\Models\ReceiptUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillReceiptController extends Controller
{
    /**
     * Stream the bill's receipt photo to its owner. The photo lives on a
     * private disk and is never linked publicly.
     */
    public function show(Bill $bill): StreamedResponse
    {
        Gate::authorize('view', $bill);

        abort_if($bill->receipt_path === null || ! ReceiptUpload::disk()->exists($bill->receipt_path), 404);

        return ReceiptUpload::disk()->response($bill->receipt_path, headers: [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Read the saved photo again and return the result as suggestions. The
     * bill's saved items stay as they are until the owner saves the form, so
     * a rescan is only offered while the bill can still be edited.
     */
    public function rescan(Bill $bill, ScanReceipt $scanReceipt): JsonResponse
    {
        Gate::authorize('update', $bill);

        abort_if($bill->receipt_path === null, 404);

        return response()->json($scanReceipt->formValues($scanReceipt->scan($bill->receipt_path)));
    }
}
