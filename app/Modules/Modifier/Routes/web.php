<?php

use App\Modules\Modifier\Controllers\ModifierGroupController;
use Illuminate\Support\Facades\Route;

/*
 * Quản lý tùy chọn món (topping, mức đường, mức đá…) — chỉ role=admin.
 */
Route::middleware(['auth', 'admin.only'])
    ->prefix('admin/modifiers')
    ->name('admin.modifiers.')
    ->group(function () {
        Route::get('/', [ModifierGroupController::class, 'index'])->name('index');
        Route::get('create', [ModifierGroupController::class, 'create'])->name('create');
        Route::post('/', [ModifierGroupController::class, 'store'])->name('store');

        Route::get('{group}/edit', [ModifierGroupController::class, 'edit'])->name('edit');
        Route::put('{group}', [ModifierGroupController::class, 'update'])->name('update');
        Route::patch('{group}/status', [ModifierGroupController::class, 'toggle'])->name('toggle');
        Route::delete('{group}', [ModifierGroupController::class, 'destroy'])->name('destroy');
    });
