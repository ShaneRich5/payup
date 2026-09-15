<?php

use App\Http\Controllers\BillController;
use App\Http\Controllers\BillRecipientController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\RecipientController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [BillController::class, 'index'])->name('dashboard');

    Route::get('bills/create', [BillController::class, 'create'])->name('bills.create');
    Route::post('bills', [BillController::class, 'store'])->name('bills.store');

    Route::get('bills/{bill}', [BillController::class, 'show'])
        ->whereUlid('bill')
        ->name('bills.show');

    Route::get('bills/{bill}/edit', [BillController::class, 'edit'])
        ->whereUlid('bill')
        ->name('bills.edit');

    Route::patch('bills/{bill}', [BillController::class, 'update'])
        ->whereUlid('bill')
        ->name('bills.update');

    Route::post('bills/{bill}/recipients', [BillRecipientController::class, 'store'])
        ->whereUlid('bill')
        ->name('bills.recipients.store');

    Route::delete('bills/{bill}/recipients/{recipient}', [BillRecipientController::class, 'destroy'])
        ->whereUlid(['bill', 'recipient'])
        ->name('bills.recipients.destroy');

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
    Route::post('payment-methods', [PaymentMethodController::class, 'store'])->name('payment-methods.store');

    Route::patch('payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])
        ->whereUlid('paymentMethod')
        ->name('payment-methods.update');

    Route::delete('payment-methods/{paymentMethod}', [PaymentMethodController::class, 'destroy'])
        ->whereUlid('paymentMethod')
        ->name('payment-methods.destroy');
});

require __DIR__.'/settings.php';
