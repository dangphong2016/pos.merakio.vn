<?php

use App\Modules\Product\Controllers\ProductCategoryController;
use App\Modules\Product\Controllers\ProductController;
use App\Modules\Product\Controllers\RecipeController;
use Illuminate\Support\Facades\Route;

/*
 * Xem công thức pha chế (chỉ đọc) — mọi tài khoản đã đăng nhập đều tra cứu được
 * (tài khoản bếp vẫn bị RestrictKitchenDevice giữ ở màn hình bếp). Trang này
 * không có route tạo/sửa/xoá.
 */
Route::middleware(['auth'])->group(function () {
    Route::get('recipes', [RecipeController::class, 'index'])->name('recipe.index');
});

/*
 * Quản lý sản phẩm / thực đơn POS: sản phẩm, biến thể, công thức pha chế
 * và danh mục món. Chỉ tài khoản role=admin được truy cập (admin.only).
 */
Route::middleware(['auth', 'admin.only'])
    ->prefix('admin/products')
    ->name('admin.products.')
    ->group(function () {
        Route::get('import', [ProductController::class, 'importForm'])->name('import');
        Route::get('import/template', [ProductController::class, 'importTemplate'])->name('import.template');
        Route::post('import', [ProductController::class, 'importStore'])->name('import.store');

        Route::prefix('categories')->name('categories.')->group(function () {
            Route::get('import', [ProductCategoryController::class, 'importForm'])->name('import');
            Route::get('import/template', [ProductCategoryController::class, 'importTemplate'])->name('import.template');
            Route::post('import', [ProductCategoryController::class, 'importStore'])->name('import.store');

            Route::get('export', [ProductCategoryController::class, 'export'])->name('export');
            Route::get('/', [ProductCategoryController::class, 'index'])->name('index');
            Route::get('create', [ProductCategoryController::class, 'create'])->name('create');
            Route::post('/', [ProductCategoryController::class, 'store'])->name('store');
            Route::get('{category}/edit', [ProductCategoryController::class, 'edit'])->name('edit');
            Route::put('{category}', [ProductCategoryController::class, 'update'])->name('update');
            Route::patch('{category}/status', [ProductCategoryController::class, 'status'])->name('status');
            Route::delete('{category}', [ProductCategoryController::class, 'destroy'])->name('destroy');
        });

        Route::get('export', [ProductController::class, 'export'])->name('export');
        Route::get('/', [ProductController::class, 'index'])->name('index');
        Route::get('create', [ProductController::class, 'create'])->name('create');
        Route::post('/', [ProductController::class, 'store'])->name('store');
        Route::get('{product}/edit', [ProductController::class, 'edit'])->name('edit');
        Route::put('{product}', [ProductController::class, 'update'])->name('update');
        Route::patch('{product}/status', [ProductController::class, 'status'])->name('status');
        Route::patch('{product}/variants/{variant}/price', [ProductController::class, 'updateVariantPrice'])
            ->name('variants.price');
        Route::patch('{product}/restore', [ProductController::class, 'restore'])->name('restore');
        Route::delete('{product}', [ProductController::class, 'destroy'])->name('destroy');
    });
