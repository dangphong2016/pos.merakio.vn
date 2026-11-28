<?php

namespace App\Modules\Order\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Customer\Support\LoyaltyService;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderRefund;
use App\Modules\Order\Support\BoardBroadcaster;
use App\Modules\Stock\Support\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Luồng hoàn tiền / void sau khi đã thanh toán.
 *
 * Nhân viên tạo yêu cầu kèm lý do; quản lý hoặc admin duyệt/từ chối. Mọi bước
 * đều ghi vào nhật ký hoạt động và đơn gốc được đánh dấu (refund_status,
 * refunded_amount, refunded_at) thay vì xoá dữ liệu.
 */
class RefundController extends Controller
{
    /** Hàng chờ duyệt + lịch sử gần đây (quản lý / admin). */
    public function index(Request $request): View
    {
        abort_unless($request->user()->canManageStore(), 403, 'Chỉ quản lý mới được duyệt hoàn tiền.');

        return view('order::refunds.index', [
            'pending' => OrderRefund::query()
                ->with(['order.table:id,name', 'order.creator:id,name', 'requester:id,name,role'])
                ->pending()
                ->latest('id')
                ->get(),
            'recent' => OrderRefund::query()
                ->with(['order:id,code,total,payment_method', 'requester:id,name', 'approver:id,name'])
                ->whereIn('status', [OrderRefund::STATUS_APPROVED, OrderRefund::STATUS_REJECTED])
                ->latest('decided_at')
                ->limit(40)
                ->get(),
        ]);
    }

    /** Nhân viên lập yêu cầu hoàn tiền cho đơn đã thanh toán. */
    public function store(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'in:cash,transfer'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $amount = round((float) $data['amount'], 2);
        $reason = trim($data['reason']);

        $refund = DB::transaction(function () use ($order, $amount, $reason, $data) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== Order::STATUS_COMPLETED) {
                throw ValidationException::withMessages([
                    'refund' => 'Chỉ hoàn tiền được đơn đã thanh toán. Đơn '.$locked->code.' đang ở trạng thái "'.$locked->status_label.'".',
                ]);
            }

            if ($locked->pendingRefund()) {
                throw ValidationException::withMessages([
                    'refund' => 'Đơn '.$locked->code.' đang có yêu cầu hoàn tiền chờ duyệt.',
                ]);
            }

            $remaining = $locked->refundableAmount();

            if ($remaining <= 0) {
                throw ValidationException::withMessages([
                    'refund' => 'Đơn '.$locked->code.' đã được hoàn hết tiền.',
                ]);
            }

            if ($amount > $remaining + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => 'Số tiền hoàn vượt quá số còn lại của đơn (tối đa '.vnd($remaining).').',
                ]);
            }

            $refund = OrderRefund::createWithCode([
                'order_id' => $locked->id,
                'amount' => $amount,
                'method' => $data['method'],
                'reason' => $reason,
                'status' => OrderRefund::STATUS_PENDING,
                'requested_by' => auth()->id(),
                'requested_at' => now(),
            ]);

            $locked->update(['refund_status' => OrderRefund::STATUS_PENDING]);

            return $refund;
        });

        ActivityLogger::log(
            'order.refund_request',
            'Yêu cầu hoàn tiền đơn '.$order->code.': '.vnd($refund->amount)
                .' ('.$refund->method_label.') – lý do: '.$reason,
            [
                'order' => $order,
                'subject' => $refund,
                'amount' => (float) $refund->amount,
                'meta' => [
                    'refund_code' => $refund->code,
                    'reason' => $reason,
                    'refund_method' => $refund->method_label,
                ],
            ],
        );

        return back()->with('success', 'Đã gửi yêu cầu hoàn tiền '.vnd($refund->amount).' cho đơn '.$order->code.'. Chờ quản lý duyệt.');
    }

    /** Quản lý / admin duyệt yêu cầu; đơn gốc được đánh dấu đã hoàn tiền. */
    public function approve(Request $request, OrderRefund $refund): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canManageStore(), 403, 'Chỉ quản lý mới được duyệt hoàn tiền.');

        $data = $request->validate([
            'decision_note' => ['nullable', 'string', 'max:500'],
        ]);

        $result = DB::transaction(function () use ($refund, $user, $data) {
            $lockedRefund = OrderRefund::query()->lockForUpdate()->findOrFail($refund->id);

            if (! $lockedRefund->isPending()) {
                throw ValidationException::withMessages([
                    'refund' => 'Yêu cầu '.$lockedRefund->code.' đã được xử lý.',
                ]);
            }

            if ((int) $lockedRefund->requested_by === (int) $user->id && ! $user->isAdmin()) {
                abort(403, 'Không thể tự duyệt yêu cầu hoàn tiền do chính mình lập. Nhờ quản lý khác hoặc admin duyệt.');
            }

            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($lockedRefund->order_id);

            if ($lockedOrder->status !== Order::STATUS_COMPLETED) {
                throw ValidationException::withMessages([
                    'refund' => 'Đơn '.$lockedOrder->code.' không còn ở trạng thái đã thanh toán.',
                ]);
            }

            $remaining = $lockedOrder->refundableAmount();

            if ((float) $lockedRefund->amount > $remaining + 0.001) {
                throw ValidationException::withMessages([
                    'refund' => 'Số tiền hoàn ('.vnd($lockedRefund->amount).') vượt quá số còn lại của đơn ('.vnd($remaining).').',
                ]);
            }

            $newRefunded = round((float) $lockedOrder->refunded_amount + (float) $lockedRefund->amount, 2);
            $isFullRefund = $newRefunded >= (float) $lockedOrder->total - 0.001;

            $lockedOrder->fill([
                'refunded_amount' => $isFullRefund ? (float) $lockedOrder->total : $newRefunded,
                'refund_status' => OrderRefund::STATUS_APPROVED,
                'refunded_at' => now(),
                'refunded_by' => $user->id,
            ]);

            if ($isFullRefund) {
                $lockedOrder->status = Order::STATUS_REFUNDED;
            }

            $lockedOrder->save();

            $lockedRefund->update([
                'status' => OrderRefund::STATUS_APPROVED,
                'approved_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $data['decision_note'] ?? null,
            ]);

            // Hoàn / thu hồi điểm thân thiết theo tỷ lệ tiền đã hoàn của đơn.
            $loyalty = app(LoyaltyService::class)->applyRefund($lockedRefund);

            // Hoàn tiền toàn bộ = khách trả lại đơn: cộng kho như một lần nhập.
            // Hoàn một phần không trả lại hàng vì không biết món nào bị trả.
            if ($isFullRefund) {
                StockService::restockOrder($lockedOrder, $lockedRefund->code);
            }

            return [$lockedOrder, $loyalty];
        });

        [$order, $loyalty] = $result;

        ActivityLogger::log(
            'order.refund_approve',
            'Duyệt hoàn tiền đơn '.$order->code.': '.vnd($refund->amount)
                .' ('.$refund->method_label.') – lý do: '.$refund->reason,
            [
                'order' => $order,
                'subject' => $refund,
                'amount' => (float) $refund->amount,
                'meta' => [
                    'refund_code' => $refund->code,
                    'reason' => $refund->reason,
                    'refund_method' => $refund->method_label,
                    'refund_total' => (float) $order->refunded_amount,
                    'note' => $data['decision_note'] ?? null,
                ],
            ],
        );

        BoardBroadcaster::push('order.refunded');

        $message = 'Đã duyệt hoàn '.vnd($refund->amount).' cho đơn '.$order->code.'.';

        if ($loyalty['restored'] > 0 || $loyalty['reversed'] > 0) {
            $message .= ' Điểm: hoàn lại '.number_format($loyalty['restored'], 0, ',', '.')
                .' – thu hồi '.number_format($loyalty['reversed'], 0, ',', '.').' (số dư '
                .number_format($loyalty['balance'], 0, ',', '.').' điểm).';
        }

        if (($loyalty['shortfall'] ?? 0) > 0) {
            $message .= ' Lưu ý: khách đã dùng mất '.number_format($loyalty['shortfall'], 0, ',', '.')
                .' điểm nên không thu hồi đủ.';
        }

        if ($order->status === Order::STATUS_REFUNDED) {
            $message .= ' Đơn đã được đánh dấu hoàn tiền toàn bộ.';
        }

        return back()->with('success', $message);
    }

    /** Quản lý / admin từ chối yêu cầu (bắt buộc ghi lý do). */
    public function reject(Request $request, OrderRefund $refund): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canManageStore(), 403, 'Chỉ quản lý mới được xử lý hoàn tiền.');

        $data = $request->validate([
            'decision_note' => ['required', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($refund, $user, $data) {
            $lockedRefund = OrderRefund::query()->lockForUpdate()->findOrFail($refund->id);

            if (! $lockedRefund->isPending()) {
                throw ValidationException::withMessages([
                    'refund' => 'Yêu cầu '.$lockedRefund->code.' đã được xử lý.',
                ]);
            }

            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($lockedRefund->order_id);

            $lockedRefund->update([
                'status' => OrderRefund::STATUS_REJECTED,
                'approved_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => trim($data['decision_note']),
            ]);

            $lockedOrder->update([
                'refund_status' => (float) $lockedOrder->refunded_amount > 0
                    ? OrderRefund::STATUS_APPROVED
                    : OrderRefund::STATUS_REJECTED,
            ]);
        });

        ActivityLogger::log(
            'order.refund_reject',
            'Từ chối hoàn tiền đơn '.$refund->order->code.': '.vnd($refund->amount)
                .' – lý do từ chối: '.trim($data['decision_note']),
            [
                'order' => $refund->order,
                'subject' => $refund,
                'amount' => (float) $refund->amount,
                'meta' => [
                    'refund_code' => $refund->code,
                    'reason' => $refund->reason,
                    'decision_note' => trim($data['decision_note']),
                ],
            ],
        );

        return back()->with('warning', 'Đã từ chối yêu cầu hoàn tiền '.$refund->code.'.');
    }
}
