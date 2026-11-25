<?php

use App\Modules\Shift\Controllers\ShiftController;
use App\Modules\Shift\Controllers\ShiftHistoryController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('shifts')->name('shift.')->group(function () {
    Route::get('/', [ShiftController::class, 'index'])->name('index');
    Route::get('open', [ShiftController::class, 'open'])->name('open');
    Route::post('/', [ShiftController::class, 'store'])->name('store');
    Route::get('history', [ShiftHistoryController::class, 'index'])->name('history');
    Route::get('history/export', [ShiftHistoryController::class, 'export'])->name('history.export');

    Route::get('{shift}', [ShiftController::class, 'show'])->name('show');
    Route::post('{shift}/spot', [ShiftController::class, 'spot'])->name('spot');
    Route::post('{shift}/handover', [ShiftController::class, 'handover'])->name('handover');
    Route::post('{shift}/close', [ShiftController::class, 'close'])->name('close');
    Route::post('{shift}/reconcile', [ShiftController::class, 'reconcile'])->name('reconcile');
});
