<?php

use App\Modules\Users\Controllers\AccountController;
use App\Modules\Users\Controllers\AuthController;
use App\Modules\Users\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->name('auth.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [AuthController::class, 'create'])->name('login');
        Route::post('login', [AuthController::class, 'store'])
            ->middleware('throttle:6,1')
            ->name('login.store');
    });

    Route::post('logout', [AuthController::class, 'destroy'])
        ->middleware('auth')
        ->name('logout');
});

Route::middleware('auth')->prefix('profile')->name('profile.')->group(function () {
    Route::post('name', [ProfileController::class, 'updateName'])->name('name');
    Route::post('password', [ProfileController::class, 'updatePassword'])->name('password');
});

/*
 * Quản trị tài khoản nội bộ — chỉ role=admin.
 *
 * {user} là id (không dùng route model binding) để tìm được cả tài khoản đã
 * lưu trữ (soft deleted) khi khôi phục / xóa vĩnh viễn.
 */
Route::middleware(['auth', 'admin.only'])
    ->prefix('admin/users')
    ->name('admin.users.')
    ->group(function () {
        Route::get('import', [AccountController::class, 'importForm'])->name('import');
        Route::get('import/template', [AccountController::class, 'importTemplate'])->name('import.template');
        Route::post('import', [AccountController::class, 'importStore'])->name('import.store');
        Route::get('export', [AccountController::class, 'export'])->name('export');

        Route::get('/', [AccountController::class, 'index'])->name('index');
        Route::get('create', [AccountController::class, 'create'])->name('create');
        Route::post('/', [AccountController::class, 'store'])->name('store');

        Route::get('{user}/edit', [AccountController::class, 'edit'])->whereNumber('user')->name('edit');
        Route::put('{user}', [AccountController::class, 'update'])->whereNumber('user')->name('update');
        Route::patch('{user}/status', [AccountController::class, 'toggleStatus'])->whereNumber('user')->name('status');

        Route::delete('{user}', [AccountController::class, 'archive'])->whereNumber('user')->name('archive');
        Route::patch('{user}/restore', [AccountController::class, 'restore'])->whereNumber('user')->name('restore');
        Route::delete('{user}/purge', [AccountController::class, 'purge'])->whereNumber('user')->name('purge');
    });
