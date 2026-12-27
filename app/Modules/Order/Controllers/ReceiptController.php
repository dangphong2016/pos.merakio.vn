<?php

namespace App\Modules\Order\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Support\VietQr;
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

        // Đơn đã hoàn tiền vẫn in như hóa đơn đã thanh toán, kèm dấu "đã hoàn tiền".
        $charged = in_array($order->status, [Order::STATUS_COMPLETED, Order::STATUS_REFUNDED], true);
        $prebill = $request->boolean('prebill') || ! $charged;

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
            'public' => false,
            'vietQr' => $prebill ? null : VietQr::forOrder($order),
        ]);
    }

    /**
     * Bill công khai cho khách: truy cập bằng link có chữ ký (7 ngày) do
     * nhân viên gửi, không cần đăng nhập. Chỉ đơn đã thanh toán mới xem được.
     */
    public function publicShow(Request $request, Order $order): View
    {
        abort_unless(
            in_array($order->status, [Order::STATUS_COMPLETED, Order::STATUS_REFUNDED], true),
            404,
        );

        $order->loadMissing(['items.modifiers', 'table.area', 'creator']);

        return view('order::pos.receipt', [
            'order' => $order,
            'autoPrint' => false,
            'prebill' => false,
            'public' => true,
            'vietQr' => VietQr::forOrder($order),
        ]);
    }
}
