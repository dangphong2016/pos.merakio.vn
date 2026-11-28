<?php

use App\Modules\Order\Controllers\KitchenController;
use App\Modules\Order\Controllers\OrderController;
use App\Modules\Order\Controllers\OrderHistoryController;
use App\Modules\Order\Controllers\PosController;
use App\Modules\Order\Controllers\ReceiptController;
use App\Modules\Order\Controllers\RefundController;
use Illuminate\Support\Facades\Route;

// Bill công khai (link có chữ ký, 7 ngày) để gửi lại cho khách.
Route::get('bill/{order}', [ReceiptController::class, 'publicShow'])
    ->middleware('signed')
    ->name('order.receipt.public');

Route::middleware('auth')->prefix('pos')->name('order.')->group(function () {
    Route::get('/', [PosController::class, 'index'])->name('pos');
    Route::get('csrf-token', [PosController::class, 'csrfToken'])->name('csrf');

    Route::get('tables/{table}/order', [PosController::class, 'openTable'])->name('table.open');
    Route::post('takeaway', [PosController::class, 'storeTakeaway'])->name('takeaway.store');

    Route::get('orders', [OrderHistoryController::class, 'index'])->name('history');
    Route::post('orders/{order}/share', [OrderHistoryController::class, 'share'])->name('share');
    Route::post('stale-orders/close', [PosController::class, 'closeStaleOrders'])->name('stale.close');

    Route::get('orders/{order}', [PosController::class, 'edit'])->name('edit');
    Route::get('orders/{order}/receipt', [ReceiptController::class, 'show'])->name('receipt');

    Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
    Route::post('orders/{order}/refunds', [RefundController::class, 'store'])->name('refunds.store');
    Route::post('refunds/{refund}/approve', [RefundController::class, 'approve'])->name('refunds.approve');
    Route::post('refunds/{refund}/reject', [RefundController::class, 'reject'])->name('refunds.reject');

    Route::prefix('orders/{order}')->group(function () {
        Route::get('data', [OrderController::class, 'show'])->name('data');
        Route::post('items', [OrderController::class, 'storeItem'])->name('items.store');
        Route::patch('items/{item}', [OrderController::class, 'updateItem'])->name('items.update');
        Route::delete('items/{item}', [OrderController::class, 'destroyItem'])->name('items.destroy');
        Route::post('discount', [OrderController::class, 'discount'])->name('discount');
        Route::get('promotions', [OrderController::class, 'promotions'])->name('promotions');
        Route::post('promotions', [OrderController::class, 'applyPromotion'])->name('promotion.apply');
        Route::delete('promotions', [OrderController::class, 'removePromotion'])->name('promotion.remove');
        Route::post('points', [OrderController::class, 'applyPoints'])->name('points.apply');
        Route::post('note', [OrderController::class, 'updateNote'])->name('note');
        Route::post('transfer-table', [OrderController::class, 'transferTable'])->name('transfer');
        Route::post('split', [OrderController::class, 'split'])->name('split');
        Route::post('merge', [OrderController::class, 'merge'])->name('merge');
        Route::post('undo-merge', [OrderController::class, 'undoMerge'])->name('merge.undo');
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
