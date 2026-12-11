<?php

use App\Modules\Warehouse\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

/*
 * Quản lý kho (warehouses).
 * Chỉ tài khoản role=admin được truy cập (middleware admin.only).
 */
Route::middleware(['auth', 'admin.only'])
    ->prefix('admin/warehouses')
    ->name('admin.warehouses.')
    ->group(function () {
        Route::get('import', [WarehouseController::class, 'importForm'])->name('import');
        Route::get('import/template', [WarehouseController::class, 'importTemplate'])->name('import.template');
        Route::post('import', [WarehouseController::class, 'importStore'])->name('import.store');

        Route::get('/', [WarehouseController::class, 'index'])->name('index');
        Route::get('create', [WarehouseController::class, 'create'])->name('create');
        Route::post('/', [WarehouseController::class, 'store'])->name('store');
        Route::get('{warehouse}/edit', [WarehouseController::class, 'edit'])->name('edit');
        Route::put('{warehouse}', [WarehouseController::class, 'update'])->name('update');
        Route::patch('{warehouse}/status', [WarehouseController::class, 'status'])->name('status');
        Route::delete('{warehouse}', [WarehouseController::class, 'destroy'])->name('destroy');
    });
