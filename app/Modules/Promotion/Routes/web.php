<?php

use App\Modules\Promotion\Controllers\PromotionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'admin.only'])
    ->prefix('admin/promotions')
    ->name('admin.promotions.')
    ->group(function () {
        Route::get('/', [PromotionController::class, 'index'])->name('index');
        Route::get('export', [PromotionController::class, 'export'])->name('export');
        Route::get('create', [PromotionController::class, 'create'])->name('create');
        Route::post('/', [PromotionController::class, 'store'])->name('store');

        Route::get('{promotion}/edit', [PromotionController::class, 'edit'])->name('edit');
        Route::put('{promotion}', [PromotionController::class, 'update'])->name('update');
        Route::patch('{promotion}/status', [PromotionController::class, 'toggle'])->name('toggle');
        Route::post('{promotion}/duplicate', [PromotionController::class, 'duplicate'])->name('duplicate');
        Route::delete('{promotion}', [PromotionController::class, 'destroy'])->name('destroy');
    });
