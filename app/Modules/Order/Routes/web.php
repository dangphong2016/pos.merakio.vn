<?php

use App\Modules\Order\Controllers\KitchenController;
use App\Modules\Order\Controllers\OrderController;
use App\Modules\Order\Controllers\PosController;
use App\Modules\Order\Controllers\ReceiptController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('pos')->name('order.')->group(function () {
    Route::get('/', [PosController::class, 'index'])->name('pos');

    Route::get('tables/{table}/order', [PosController::class, 'openTable'])->name('table.open');
    Route::post('takeaway', [PosController::class, 'storeTakeaway'])->name('takeaway.store');

    Route::get('orders/{order}', [PosController::class, 'edit'])->name('edit');
    Route::get('orders/{order}/receipt', [ReceiptController::class, 'show'])->name('receipt');

    Route::prefix('orders/{order}')->group(function () {
        Route::get('data', [OrderController::class, 'show'])->name('data');
        Route::post('items', [OrderController::class, 'storeItem'])->name('items.store');
        Route::patch('items/{item}', [OrderController::class, 'updateItem'])->name('items.update');
        Route::delete('items/{item}', [OrderController::class, 'destroyItem'])->name('items.destroy');
        Route::post('discount', [OrderController::class, 'discount'])->name('discount');
        Route::post('note', [OrderController::class, 'updateNote'])->name('note');
        Route::post('transfer-table', [OrderController::class, 'transferTable'])->name('transfer');
        Route::post('confirm', [OrderController::class, 'confirm'])->name('confirm');
        Route::get('kitchen-ticket', [KitchenController::class, 'ticket'])->name('kitchen.ticket');
        Route::get('labels', [KitchenController::class, 'labels'])->name('labels');
        Route::post('checkout', [OrderController::class, 'checkout'])->name('checkout');
        Route::post('cancel', [OrderController::class, 'cancel'])->name('cancel');
    });
});

Route::middleware('auth')->prefix('kitchen')->name('order.kitchen.')->group(function () {
    Route::get('/', [KitchenController::class, 'index'])->name('index');
    Route::get('data', [KitchenController::class, 'data'])->name('data');
    Route::patch('items/{item}', [KitchenController::class, 'updateStatus'])->name('item');
});
