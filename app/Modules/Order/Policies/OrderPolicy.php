<?php

namespace App\Modules\Order\Policies;

use App\Models\User;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderRefund;

/**
 * Quyền thao tác trên một đơn hàng.
 *
 * Nguyên tắc: quản lý/admin được làm mọi thứ; nhân viên thao tác bình thường
 * trên đơn đang mở, nhưng giảm giá và hủy đơn bị chặn ở ngưỡng cấu hình để
 * tránh thất thoát doanh thu.
 */
class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return true;
    }

    public function update(User $user, Order $order): bool
    {
        return $user->canManageStore() || $order->isOpen();
    }

    public function checkout(User $user, Order $order): bool
    {
        return $this->update($user, $order);
    }

    /**
     * Giảm giá vượt ngưỡng cho phép của nhân viên thì cần quản lý.
     * Ngưỡng hiệu lực = max(số tiền cố định, phần trăm trên tạm tính).
     */
    public function discount(User $user, Order $order, float|int|string|null $amount = 0): bool
    {
        if ($user->canManageStore()) {
            return true;
        }

        $amount = (float) $amount;
        $limit = (float) config('pos.discount_staff_limit_amount', 20000);
        $percent = (float) config('pos.discount_staff_limit_percent', 5);
        $byPercent = $percent > 0 ? (float) $order->subtotal * $percent / 100 : 0.0;

        return $amount <= max($limit, $byPercent);
    }

    /**
     * Nhân viên chỉ hủy được đơn chưa có món (đơn nháp); đơn đã gọi món
     * phải do quản lý hủy, trừ khi bật POS_CANCEL_STAFF_ALLOWED.
     */
    public function cancelOrder(User $user, Order $order): bool
    {
        if ($user->canManageStore() || config('pos.cancel_staff_allowed', false)) {
            return true;
        }

        return $order->items()->count() === 0;
    }

    public function viewActivity(User $user, Order $order): bool
    {
        return $user->canManageStore();
    }

    /** Nhân viên được lập yêu cầu hoàn tiền cho đơn đã thu tiền. */
    public function requestRefund(User $user, Order $order): bool
    {
        return $order->isRefundable();
    }

    /** Quản lý/admin duyệt; không tự duyệt yêu cầu của chính mình trừ admin. */
    public function decideRefund(User $user, OrderRefund $refund): bool
    {
        if (! $user->canManageStore()) {
            return false;
        }

        return $refund->requested_by !== $user->id || $user->isAdmin();
    }
}
