<?php

use App\Http\Controllers\BillController;
use App\Http\Controllers\BillItemSplitController;
use App\Http\Controllers\BillReceiptController;
use App\Http\Controllers\BillRecipientController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\PaymentRequestController;
use App\Http\Controllers\PreviewLinkController;
use App\Http\Controllers\ReceiptScanController;
use App\Http\Controllers\RecipientController;
use Illuminate\Support\Facades\Route;

// Health check for monitoring and load balancers
Route::get('health', fn () => response()->json(['status' => 'ok'], 200));

Route::inertia('/', 'welcome')->name('home');

// Public: no auth, opened by whoever was sent the link.
Route::middleware('throttle:public-links')->group(function () {
    Route::get('preview/{token}', [PreviewLinkController::class, 'show'])->name('preview.show');
    Route::get('pay/{token}', [PaymentRequestController::class, 'show'])->name('payment-requests.show');
});
Route::post('pay/{token}/report-paid', [PaymentRequestController::class, 'reportPaid'])
    ->middleware('throttle:payment-request-reports')
    ->name('payment-requests.report-paid');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [BillController::class, 'index'])->name('dashboard');

    Route::get('bills/create', [BillController::class, 'create'])->name('bills.create');
    Route::post('bills', [BillController::class, 'store'])->name('bills.store');

    Route::post('receipt-scans', [ReceiptScanController::class, 'store'])
        ->middleware('throttle:receipt-scans')
        ->name('receipt-scans.store');

    Route::post('receipt-scans/{receiptUpload}/rescan', [ReceiptScanController::class, 'rescan'])
        ->whereUlid('receiptUpload')
        ->middleware('throttle:receipt-scans')
        ->name('receipt-scans.rescan');

    Route::get('bills/{bill}/receipt', [BillReceiptController::class, 'show'])
        ->whereUlid('bill')
        ->name('bills.receipt.show');

    Route::post('bills/{bill}/receipt/rescan', [BillReceiptController::class, 'rescan'])
        ->whereUlid('bill')
        ->middleware('throttle:receipt-scans')
        ->name('bills.receipt.rescan');

    Route::get('bills/{bill}', [BillController::class, 'show'])
        ->whereUlid('bill')
        ->name('bills.show');

    Route::get('bills/{bill}/edit', [BillController::class, 'edit'])
        ->whereUlid('bill')
        ->name('bills.edit');

    Route::patch('bills/{bill}', [BillController::class, 'update'])
        ->whereUlid('bill')
        ->name('bills.update');

    Route::get('bills/{bill}/splits', [BillItemSplitController::class, 'index'])
        ->whereUlid('bill')
        ->name('bills.splits.index');

    Route::patch('bills/{bill}/items/{item}/splits', [BillItemSplitController::class, 'update'])
        ->whereUlid(['bill', 'item'])
        ->name('bills.items.splits.update');

    Route::post('bills/{bill}/recipients', [BillRecipientController::class, 'store'])
        ->whereUlid('bill')
        ->name('bills.recipients.store');

    Route::post('bills/{bill}/recipients/me', [BillRecipientController::class, 'storeSelf'])
        ->whereUlid('bill')
        ->name('bills.recipients.store-self');

    Route::delete('bills/{bill}/recipients/{recipient}', [BillRecipientController::class, 'destroy'])
        ->whereUlid(['bill', 'recipient'])
        ->name('bills.recipients.destroy');

    Route::post('bills/{bill}/payment-requests', [PaymentRequestController::class, 'store'])
        ->whereUlid('bill')
        ->middleware('throttle:payment-requests')
        ->name('bills.payment-requests.store');

    Route::get('recipients', [RecipientController::class, 'index'])->name('recipients.index');
    Route::post('recipients', [RecipientController::class, 'store'])->name('recipients.store');

    Route::patch('recipients/{recipient}', [RecipientController::class, 'update'])
        ->whereUlid('recipient')
        ->name('recipients.update');

    Route::delete('recipients/{recipient}', [RecipientController::class, 'destroy'])
        ->whereUlid('recipient')
        ->name('recipients.destroy');

    Route::get('payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
    Route::get('payment-methods/preview', [PaymentMethodController::class, 'preview'])->name('payment-methods.preview');
    Route::post('payment-methods', [PaymentMethodController::class, 'store'])
        ->middleware('throttle:owner-writes')
        ->name('payment-methods.store');

    Route::patch('payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])
        ->whereUlid('paymentMethod')
        ->middleware('throttle:owner-writes')
        ->name('payment-methods.update');

    Route::delete('payment-methods/{paymentMethod}', [PaymentMethodController::class, 'destroy'])
        ->whereUlid('paymentMethod')
        ->middleware('throttle:owner-writes')
        ->name('payment-methods.destroy');

    Route::post('payment-methods/preview/links', [PreviewLinkController::class, 'store'])
        ->middleware('throttle:owner-writes')
        ->name('preview-links.store');

    Route::delete('payment-methods/preview/links/{previewLink}', [PreviewLinkController::class, 'destroy'])
        ->whereUlid('previewLink')
        ->middleware('throttle:owner-writes')
        ->name('preview-links.destroy');

    Route::get('payment-requests', [PaymentRequestController::class, 'index'])->name('payment-requests.index');

    Route::post('payment-requests/{paymentRequest}/mark-paid', [PaymentRequestController::class, 'markPaid'])
        ->whereUlid('paymentRequest')
        ->middleware('throttle:payment-requests')
        ->name('payment-requests.mark-paid');

    Route::post('payment-requests/{paymentRequest}/cancel', [PaymentRequestController::class, 'cancel'])
        ->whereUlid('paymentRequest')
        ->middleware('throttle:payment-requests')
        ->name('payment-requests.cancel');

    Route::post('payment-requests/{paymentRequest}/remind', [PaymentRequestController::class, 'remind'])
        ->whereUlid('paymentRequest')
        ->middleware('throttle:payment-requests')
        ->name('payment-requests.remind');

    Route::post('payment-requests/{paymentRequest}/dismiss-report', [PaymentRequestController::class, 'dismissReport'])
        ->whereUlid('paymentRequest')
        ->middleware('throttle:payment-requests')
        ->name('payment-requests.dismiss-report');
});

require __DIR__.'/settings.php';
