<?php

use App\Modules\Setting\Controllers\SettingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'admin.only'])
    ->prefix('admin/settings')
    ->name('admin.settings.')
    ->group(function () {
        Route::get('/', [SettingController::class, 'index'])->name('index');
        Route::put('{group}', [SettingController::class, 'update'])->name('update');
        Route::post('{group}/reset', [SettingController::class, 'reset'])->name('reset');
    });
