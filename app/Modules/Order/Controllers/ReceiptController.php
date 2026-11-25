<?php

namespace App\Modules\Order\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Order\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    /**
     * Printable receipt (80mm thermal). Add ?auto=1 to open the print dialog
     * automatically, ?prebill=1 for a temporary bill before payment.
     */
    public function show(Request $request, Order $order): View
    {
        $order->loadMissing(['items.modifiers', 'table.area', 'creator']);

        $prebill = $request->boolean('prebill') || $order->status !== Order::STATUS_COMPLETED;

        ActivityLogger::log(
            $prebill ? 'print.prebill' : 'print.receipt',
            ($prebill ? 'In tạm tính' : 'In bill').' đơn '.$order->code.' – '.vnd($order->total),
            [
                'order' => $order,
                'amount' => (float) $order->total,
                'dedupe' => 2,
            ],
        );

        return view('order::pos.receipt', [
            'order' => $order,
            'autoPrint' => $request->boolean('auto'),
            'prebill' => $prebill,
        ]);
    }
}
