<?php

use App\Modules\Stock\Controllers\InventoryController;
use App\Modules\Stock\Controllers\IssueController;
use App\Modules\Stock\Controllers\MovementController;
use App\Modules\Stock\Controllers\ReceiptController;
use App\Modules\Stock\Controllers\StockOverviewController;
use App\Modules\Stock\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;

/*
 * Tồn kho nhanh - chỉ đọc, mọi tài khoản đã đăng nhập đều xem được.
 * Không có thao tác ghi: nhập/xuất/điều chỉnh vẫn nằm trong nhóm admin bên dưới.
 */
Route::middleware(['auth'])
    ->prefix('stock')
    ->name('stock.')
    ->group(function () {
        Route::get('export', [StockOverviewController::class, 'export'])->name('export');
        Route::get('/', [StockOverviewController::class, 'index'])->name('overview');
    });

/*
 * Quản lý kho: tồn kho, phiếu nhập, phiếu xuất và nhật ký biến động.
 * CHỈ tài khoản role=admin được xem và thao tác toàn bộ module này.
 * Các role khác (manager, staff, kitchen) bị chặn ở cả route lẫn menu.
 */
Route::middleware(['auth', 'admin.only'])
    ->prefix('admin/stock')
    ->name('admin.stock.')
    ->group(function () {
        Route::get('export', [InventoryController::class, 'export'])->name('export');
        Route::get('/', [InventoryController::class, 'index'])->name('inventory');
        Route::post('adjust', [InventoryController::class, 'adjust'])->name('adjust');
        Route::post('threshold', [InventoryController::class, 'threshold'])->name('threshold');

        Route::get('receipts/import', [ReceiptController::class, 'importForm'])->name('receipts.import');
        Route::get('receipts/import/template', [ReceiptController::class, 'importTemplate'])->name('receipts.import.template');
        Route::post('receipts/import', [ReceiptController::class, 'importStore'])->name('receipts.import.store');

        Route::get('receipts/export', [ReceiptController::class, 'export'])->name('receipts.export');
        Route::get('receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('receipts/create', [ReceiptController::class, 'create'])->name('receipts.create');
        Route::post('receipts', [ReceiptController::class, 'store'])->name('receipts.store');
        Route::get('receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');

        Route::get('issues/import', [IssueController::class, 'importForm'])->name('issues.import');
        Route::get('issues/import/template', [IssueController::class, 'importTemplate'])->name('issues.import.template');
        Route::post('issues/import', [IssueController::class, 'importStore'])->name('issues.import.store');

        Route::get('issues/export', [IssueController::class, 'export'])->name('issues.export');
        Route::get('issues', [IssueController::class, 'index'])->name('issues.index');
        Route::get('issues/create', [IssueController::class, 'create'])->name('issues.create');
        Route::post('issues', [IssueController::class, 'store'])->name('issues.store');
        Route::get('issues/{issue}', [IssueController::class, 'show'])->name('issues.show');

        Route::get('movements/export', [MovementController::class, 'export'])->name('movements.export');
        Route::get('movements', [MovementController::class, 'index'])->name('movements.index');

        Route::prefix('suppliers')
            ->name('suppliers.')
            ->group(function () {
                Route::get('import', [SupplierController::class, 'importForm'])->name('import');
                Route::get('import/template', [SupplierController::class, 'importTemplate'])->name('import.template');
                Route::post('import', [SupplierController::class, 'importStore'])->name('import.store');

                Route::get('export', [SupplierController::class, 'export'])->name('export');
                Route::get('/', [SupplierController::class, 'index'])->name('index');
                Route::get('create', [SupplierController::class, 'create'])->name('create');
                Route::post('/', [SupplierController::class, 'store'])->name('store');
                Route::get('{supplier}/edit', [SupplierController::class, 'edit'])->name('edit');
                Route::put('{supplier}', [SupplierController::class, 'update'])->name('update');
                Route::patch('{supplier}/status', [SupplierController::class, 'status'])->name('status');
                Route::delete('{supplier}', [SupplierController::class, 'destroy'])->name('destroy');
            });
    });
