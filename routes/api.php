<?php

use App\Http\Controllers\Api\V1\AuthTokenController;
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
