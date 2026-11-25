<?php

use App\Modules\Report\Controllers\SalesReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'admin.only'])
    ->prefix('admin/reports')
    ->name('admin.reports.')
    ->group(function () {
        Route::get('/', [SalesReportController::class, 'index'])->name('index');
    });
