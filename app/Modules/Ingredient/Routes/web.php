<?php

use App\Modules\Ingredient\Controllers\IngredientController;
use App\Modules\Ingredient\Controllers\IngredientGroupController;
use App\Modules\Ingredient\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

/*
 * Quản lý nguyên liệu pha chế: nguyên liệu, nhóm nguyên liệu và đơn vị tính.
 * Chỉ tài khoản role=admin được truy cập (middleware admin.only).
 */
Route::middleware(['auth', 'admin.only'])
    ->prefix('admin/ingredients')
    ->name('admin.ingredients.')
    ->group(function () {
        Route::get('import', [IngredientController::class, 'importForm'])->name('import');
        Route::get('import/template', [IngredientController::class, 'importTemplate'])->name('import.template');
        Route::post('import', [IngredientController::class, 'importStore'])->name('import.store');

        Route::prefix('groups')->name('groups.')->group(function () {
            Route::get('import', [IngredientGroupController::class, 'importForm'])->name('import');
            Route::get('import/template', [IngredientGroupController::class, 'importTemplate'])->name('import.template');
            Route::post('import', [IngredientGroupController::class, 'importStore'])->name('import.store');
            Route::get('export', [IngredientGroupController::class, 'export'])->name('export');

            Route::get('/', [IngredientGroupController::class, 'index'])->name('index');
            Route::get('create', [IngredientGroupController::class, 'create'])->name('create');
            Route::post('/', [IngredientGroupController::class, 'store'])->name('store');
            Route::get('{group}/edit', [IngredientGroupController::class, 'edit'])->name('edit');
            Route::put('{group}', [IngredientGroupController::class, 'update'])->name('update');
            Route::patch('{group}/status', [IngredientGroupController::class, 'status'])->name('status');
            Route::delete('{group}', [IngredientGroupController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('units')->name('units.')->group(function () {
            Route::get('import', [UnitController::class, 'importForm'])->name('import');
            Route::get('import/template', [UnitController::class, 'importTemplate'])->name('import.template');
            Route::post('import', [UnitController::class, 'importStore'])->name('import.store');
            Route::get('export', [UnitController::class, 'export'])->name('export');

            Route::get('/', [UnitController::class, 'index'])->name('index');
            Route::get('create', [UnitController::class, 'create'])->name('create');
            Route::post('/', [UnitController::class, 'store'])->name('store');
            Route::get('{unit}/edit', [UnitController::class, 'edit'])->name('edit');
            Route::put('{unit}', [UnitController::class, 'update'])->name('update');
            Route::delete('{unit}', [UnitController::class, 'destroy'])->name('destroy');
        });

        Route::get('export', [IngredientController::class, 'export'])->name('export');
        Route::get('/', [IngredientController::class, 'index'])->name('index');
        Route::get('create', [IngredientController::class, 'create'])->name('create');
        Route::post('/', [IngredientController::class, 'store'])->name('store');
        Route::get('{ingredient}/edit', [IngredientController::class, 'edit'])->name('edit');
        Route::put('{ingredient}', [IngredientController::class, 'update'])->name('update');
        Route::patch('{ingredient}/status', [IngredientController::class, 'status'])->name('status');
        Route::delete('{ingredient}', [IngredientController::class, 'destroy'])->name('destroy');
    });
