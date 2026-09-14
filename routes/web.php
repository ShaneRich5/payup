<?php

use App\Http\Controllers\BillController;
use App\Http\Controllers\ParticipantController;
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

    Route::post('bills/{bill}/participants', [ParticipantController::class, 'store'])
        ->whereUlid('bill')
        ->name('bills.participants.store');

    Route::delete('bills/{bill}/participants/{participant}', [ParticipantController::class, 'destroy'])
        ->whereUlid(['bill', 'participant'])
        ->name('bills.participants.destroy');
});

require __DIR__.'/settings.php';
