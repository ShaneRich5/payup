<?php

use App\Http\Controllers\BillController;
use App\Http\Controllers\BillRecipientController;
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
});

require __DIR__.'/settings.php';
