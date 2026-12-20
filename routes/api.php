<?php

use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\BillController;
use App\Http\Controllers\Api\V1\BillItemSplitController;
use App\Http\Controllers\Api\V1\BillPaymentRequestController;
use App\Http\Controllers\Api\V1\BillRecipientController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PaymentMethodController;
use App\Http\Controllers\Api\V1\PaymentProviderController;
use App\Http\Controllers\Api\V1\PaymentRequestController;
use App\Http\Controllers\Api\V1\PreviewLinkController;
use App\Http\Controllers\Api\V1\ReceiptScanController;
use App\Http\Controllers\Api\V1\RecipientController;
use App\Http\Controllers\Api\V1\RegisterController;
use Illuminate\Support\Facades\Route;

/*
| Versioned JSON API for the mobile app (and later an MCP server). Token auth
| via Sanctum; every endpoint calls the same actions as the web controllers.
| See docs/api.md.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/token', [AuthTokenController::class, 'store'])
        ->middleware('throttle:api-token')
        ->name('auth.token.store');

    Route::post('auth/register', [RegisterController::class, 'store'])
        ->middleware('throttle:api-register')
        ->name('auth.register');

    Route::middleware('auth:sanctum')->group(function () {
        Route::delete('auth/token', [AuthTokenController::class, 'destroy'])->name('auth.token.destroy');
        Route::get('me', [MeController::class, 'show'])->name('me');
        Route::delete('me', [MeController::class, 'destroy'])->name('me.destroy');

        Route::apiResource('recipients', RecipientController::class)
            ->whereUlid('recipient');

        Route::get('payment-providers', [PaymentProviderController::class, 'index'])->name('payment-providers.index');

        Route::apiResource('payment-methods', PaymentMethodController::class)
            ->parameters(['payment-methods' => 'paymentMethod'])
            ->whereUlid('paymentMethod')
            ->middlewareFor(['store', 'update', 'destroy'], 'throttle:owner-writes');

        Route::apiResource('preview-links', PreviewLinkController::class)
            ->only(['index', 'store', 'destroy'])
            ->parameters(['preview-links' => 'previewLink'])
            ->whereUlid('previewLink')
            ->middlewareFor(['store', 'destroy'], 'throttle:owner-writes');

        Route::post('receipt-scans', [ReceiptScanController::class, 'store'])
            ->middleware('throttle:receipt-scans')
            ->name('receipt-scans.store');

        Route::post('receipt-scans/{receiptUpload}/rescan', [ReceiptScanController::class, 'rescan'])
            ->whereUlid('receiptUpload')
            ->middleware('throttle:receipt-scans')
            ->name('receipt-scans.rescan');

        /*
        | Bills (phase 2, #73): the bill itself, who is on it, how each item is
        | split, and sending its payment requests. Every write that changes
        | what someone owes goes through BillPolicy::update.
        */
        Route::apiResource('bills', BillController::class)
            ->only(['index', 'store', 'show', 'update'])
            ->whereUlid('bill');

        Route::post('bills/{bill}/recipients', [BillRecipientController::class, 'store'])
            ->whereUlid('bill')
            ->name('bills.recipients.store');

        Route::post('bills/{bill}/recipients/me', [BillRecipientController::class, 'storeSelf'])
            ->whereUlid('bill')
            ->name('bills.recipients.store-self');

        Route::delete('bills/{bill}/recipients/{recipient}', [BillRecipientController::class, 'destroy'])
            ->whereUlid(['bill', 'recipient'])
            ->name('bills.recipients.destroy');

        Route::put('bills/{bill}/items/{item}/split', [BillItemSplitController::class, 'update'])
            ->whereUlid(['bill', 'item'])
            ->name('bills.items.split.update');

        Route::delete('bills/{bill}/items/{item}/split', [BillItemSplitController::class, 'destroy'])
            ->whereUlid(['bill', 'item'])
            ->name('bills.items.split.destroy');

        Route::get('bills/{bill}/payment-requests', [BillPaymentRequestController::class, 'index'])
            ->whereUlid('bill')
            ->name('bills.payment-requests.index');

        Route::post('bills/{bill}/payment-requests', [BillPaymentRequestController::class, 'store'])
            ->whereUlid('bill')
            ->name('bills.payment-requests.store');
    });

    // Payment requests after they're sent. Sending lives with the bill endpoints.
    Route::middleware('auth:sanctum')->prefix('payment-requests')->name('payment-requests.')->group(function () {
        Route::get('/', [PaymentRequestController::class, 'index'])->name('index');
        Route::get('{paymentRequest}', [PaymentRequestController::class, 'show'])->whereUlid('paymentRequest')->name('show');
        Route::post('{paymentRequest}/mark-paid', [PaymentRequestController::class, 'markPaid'])->whereUlid('paymentRequest')->middleware('throttle:payment-requests')->name('mark-paid');
        Route::post('{paymentRequest}/dismiss-report', [PaymentRequestController::class, 'dismissReport'])->whereUlid('paymentRequest')->middleware('throttle:payment-requests')->name('dismiss-report');
        Route::post('{paymentRequest}/remind', [PaymentRequestController::class, 'remind'])->whereUlid('paymentRequest')->middleware('throttle:payment-requests')->name('remind');
        Route::post('{paymentRequest}/cancel', [PaymentRequestController::class, 'cancel'])->whereUlid('paymentRequest')->middleware('throttle:payment-requests')->name('cancel');
    });
});
