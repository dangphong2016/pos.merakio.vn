<?php

use App\Modules\Dining\Controllers\AreaController;
use App\Modules\Dining\Controllers\DiningController;
use App\Modules\Dining\Controllers\PublicMenuController;
use App\Modules\Dining\Controllers\QrController;
use App\Modules\Dining\Controllers\TableController;
use Illuminate\Support\Facades\Route;

/*
 * Menu QR công khai tại bàn: khách quét mã, không cần đăng nhập.
 * Token dài 48 ký tự nằm trong URL nên phải giới hạn tần suất gọi.
 */
Route::middleware('throttle:60,1')
    ->get('menu/{token}', [PublicMenuController::class, 'show'])
    ->name('dining.menu.show');

Route::middleware('throttle:20,1')
    ->post('menu/{token}', [PublicMenuController::class, 'store'])
    ->name('dining.menu.order');

/*
 * Quản lý bàn & khu vực (sơ đồ bàn, danh sách bàn, khu vực, in mã QR):
 * chỉ dành cho tài khoản role=admin. Các role khác chỉ dùng menu QR gọi món
 * công khai (dining.menu.*) mà không cần tài khoản.
 */
Route::middleware(['auth', 'admin.only'])
    ->prefix('admin/dining')
    ->name('admin.dining.')
    ->group(function () {
        Route::get('/', [DiningController::class, 'index'])->name('index');

        Route::prefix('areas')->name('areas.')->group(function () {
            Route::get('import', [AreaController::class, 'importForm'])->name('import');
            Route::get('import/template', [AreaController::class, 'importTemplate'])->name('import.template');
            Route::post('import', [AreaController::class, 'importStore'])->name('import.store');

            Route::get('/', [AreaController::class, 'index'])->name('index');
            Route::get('create', [AreaController::class, 'create'])->name('create');
            Route::post('/', [AreaController::class, 'store'])->name('store');
            Route::get('{area}/edit', [AreaController::class, 'edit'])->name('edit');
            Route::put('{area}', [AreaController::class, 'update'])->name('update');
            Route::patch('{area}/status', [AreaController::class, 'toggle'])->name('toggle');
            Route::delete('{area}', [AreaController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('tables')->name('tables.')->group(function () {
            Route::get('import', [TableController::class, 'importForm'])->name('import');
            Route::get('import/template', [TableController::class, 'importTemplate'])->name('import.template');
            Route::post('import', [TableController::class, 'importStore'])->name('import.store');

            Route::get('/', [TableController::class, 'index'])->name('index');
            Route::get('create', [TableController::class, 'create'])->name('create');
            Route::post('/', [TableController::class, 'store'])->name('store');
            Route::get('{table}/edit', [TableController::class, 'edit'])->name('edit');
            Route::put('{table}', [TableController::class, 'update'])->name('update');
            Route::patch('{table}/status', [TableController::class, 'status'])->name('status');
            Route::patch('{table}/active', [TableController::class, 'active'])->name('active');
            Route::delete('{table}', [TableController::class, 'destroy'])->name('destroy');
            Route::post('{table}/qr', [QrController::class, 'regenerate'])->name('qr');
        });

        Route::get('qr', [QrController::class, 'index'])->name('qr');
    });
