<?php

use App\Modules\Audit\Controllers\ActivityLogController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'store.manager'])
    ->prefix('admin/activity')
    ->name('admin.activity.')
    ->group(function () {
        Route::get('/', [ActivityLogController::class, 'index'])->name('index');
        Route::get('export', [ActivityLogController::class, 'export'])->name('export');
        Route::get('orders/{order}', [ActivityLogController::class, 'order'])->name('order');
    });
