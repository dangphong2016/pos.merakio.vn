<?php

namespace App\Modules\Customer\Support;

use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerPointTransaction;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderRefund;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Toàn bộ logic tích / dùng điểm khách hàng thân thiết.
 *
 * Quy ước:
 * - Điểm chỉ bị trừ khi đơn thanh toán thành công (settle), không trừ lúc áp dụng.
 * - Mỗi đơn có tối đa 1 giao dịch earn và 1 redeem (unique order_id + type).
 * - Customer::points_balance là số dư hiện tại; mọi thay đổi đều ghi log kèm balance_after.
 */
class LoyaltyService
{
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === null || $digits === '') {
            return null;
        }

        // +84 / 84xxxxxxxxx -> 0xxxxxxxxx
        if (str_starts_with($digits, '84') && strlen($digits) >= 11) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }

    /** Tìm khách theo SĐT đã chuẩn hoá (dùng cho tra cứu POS). */
    public static function findByPhone(?string $phone): ?Customer
    {
        $phone = static::normalizePhone($phone);

        return $phone ? Customer::query()->where('phone', $phone)->first() : null;
    }

    /** Tìm hoặc tạo khách từ tên + SĐT. Trả null nếu không có SĐT. */
    public static function findOrCreate(?string $name, ?string $phone): ?Customer
    {
        $phone = static::normalizePhone($phone);

        if (! $phone) {
            return null;
        }

        $customer = Customer::query()->where('phone', $phone)->first();

        if ($customer) {
            return $customer;
        }

        $customer = Customer::query()->create([
            'name' => trim((string) $name) !== '' ? trim((string) $name) : 'Khách '.substr($phone, -4),
            'phone' => $phone,
            'tier' => 'new',
            'points_balance' => 0,
        ]);

        if (! $customer->code) {
            $customer->code = 'KH'.str_pad((string) $customer->id, 5, '0', STR_PAD_LEFT);
            $customer->saveQuietly();
        }

        return $customer;
    }

    /** Gắn khách vào đơn (đồng thời cập nhật tên/SĐT hiển thị trên đơn). */
    public static function attach(Order $order, ?Customer $customer): void
    {
        if (! $customer) {
            $order->customer_id = null;

            return;
        }

        $order->customer_id = $customer->id;
        $order->customer_name = $customer->name;
        $order->customer_phone = $customer->phone;
    }

    /** Điểm cơ bản (chưa nhân hạng) cho một số tiền. */
    public static function basePoints(float $amount): int
    {
        $per = max(1, (int) config('loyalty.earn.amount_per_point', 10000));

        return (int) floor(max(0, $amount) / $per);
    }

    public static function pointsForAmount(float $amount, ?string $tier = null): int
    {
        $multiplier = (float) (Customer::tierConfig($tier)['multiplier'] ?? 1.0);

        return (int) floor(static::basePoints($amount) * max(0, $multiplier));
    }

    public static function pointValue(): float
    {
        return (float) config('loyalty.redeem.point_value', 1000);
    }

    public static function minRedeem(): int
    {
        return max(1, (int) config('loyalty.redeem.min_points', 10));
    }

    public static function maxPercent(): float
    {
        return max(0, min(100, (float) config('loyalty.redeem.max_percent', 50)));
    }

    /** Giá trị tối đa được giảm bằng điểm cho đơn hiện tại. */
    public function maxRedeemable(Order $order, Customer $customer): int
    {
        $payable = max(0, (float) $order->subtotal - (float) $order->promotion_discount - (float) $order->discount_amount);
        $capByPercent = (int) floor(($payable * static::maxPercent() / 100) / static::pointValue());

        return max(0, min((int) $customer->points_balance, $capByPercent));
    }

    /**
     * Áp dụng điểm cho đơn đang mở. $points = 0 để bỏ dùng điểm.
     *
     * @throws ValidationException
     */
    public function applyPoints(Order $order, int $points): Order
    {
        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['points' => 'Đơn đã kết thúc, không thể dùng điểm.']);
        }

        $customer = $order->customer_id ? Customer::query()->find($order->customer_id) : null;

        // Đơn có SĐT nhưng chưa gắn khách (nhập nhanh): tự gắn để dùng điểm được.
        if (! $customer && $order->customer_phone) {
            $customer = static::findOrCreate($order->customer_name, $order->customer_phone);

            if ($customer) {
                $order->customer_id = $customer->id;
            }
        }

        if (! $customer) {
            throw ValidationException::withMessages(['points' => 'Đơn chưa gắn khách hàng thân thiết.']);
        }

        $points = (int) $points;

        if ($points <= 0) {
            $order->points_redeemed = 0;
            $order->points_discount = 0;
            $order->recalculate()->save();

            return $order;
        }

        $min = static::minRedeem();

        if ($points < $min) {
            throw ValidationException::withMessages([
                'points' => 'Cần dùng tối thiểu '.number_format($min, 0, ',', '.').' điểm.',
            ]);
        }

        $max = $this->maxRedeemable($order, $customer);

        if ($points > $max) {
            throw ValidationException::withMessages([
                'points' => $max > 0
                    ? 'Chỉ được dùng tối đa '.number_format($max, 0, ',', '.').' điểm cho đơn này.'
                    : 'Đơn hàng này chưa đủ điều kiện dùng điểm.',
            ]);
        }

        if ($points > (int) $customer->points_balance) {
            throw ValidationException::withMessages(['points' => 'Khách không đủ điểm.']);
        }

        $order->points_redeemed = $points;
        $order->points_discount = $points * static::pointValue();
        $order->recalculate()->save();

        return $order;
    }

    /**
     * Chốt điểm khi thanh toán: trừ điểm đã dùng, cộng điểm mới, cập nhật tổng chi tiêu.
     * Idempotent theo loyalty_settled_at + unique (order_id, type).
     *
     * @return array{earned: int, redeemed: int, balance: int, customer: ?Customer}
     */
    public function settle(Order $order): array
    {
        return DB::transaction(function () use ($order) {
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->loyalty_settled_at) {
                $customer = $order->customer_id ? Customer::query()->find($order->customer_id) : null;

                return [
                    'earned' => (int) $order->points_earned,
                    'redeemed' => (int) $order->points_redeemed,
                    'balance' => (int) ($customer->points_balance ?? 0),
                    'customer' => $customer,
                ];
            }

            $customer = $order->customer_id
                ? Customer::query()->lockForUpdate()->find($order->customer_id)
                : null;

            // Đơn có SĐT nhưng chưa gắn khách (đơn cũ / nhập nhanh): tạo & gắn luôn.
            if (! $customer && $order->customer_phone) {
                $customer = static::findOrCreate($order->customer_name, $order->customer_phone);

                if ($customer) {
                    $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);
                    $order->customer_id = $customer->id;
                }
            }

            if (! $customer) {
                $order->loyalty_settled_at = now();
                $order->save();

                return ['earned' => 0, 'redeemed' => 0, 'balance' => 0, 'customer' => null];
            }

            $redeemed = (int) $order->points_redeemed;

            if ($redeemed > 0) {
                if ($redeemed > (int) $customer->points_balance) {
                    throw ValidationException::withMessages([
                        'points' => 'Khách không còn đủ '.number_format($redeemed, 0, ',', '.').' điểm để trừ. Bỏ dùng điểm rồi thử lại.',
                    ]);
                }

                $customer->points_balance -= $redeemed;

                CustomerPointTransaction::query()->create([
                    'customer_id' => $customer->id,
                    'order_id' => $order->id,
                    'type' => CustomerPointTransaction::TYPE_REDEEM,
                    'points' => -$redeemed,
                    'balance_after' => $customer->points_balance,
                    'amount' => (float) $order->points_discount,
                    'note' => 'Dùng điểm cho đơn '.$order->code,
                    'created_by' => auth()->id(),
                ]);
            }

            $earned = static::pointsForAmount((float) $order->total, $customer->tier);

            if ($earned > 0) {
                $customer->points_balance += $earned;

                CustomerPointTransaction::query()->create([
                    'customer_id' => $customer->id,
                    'order_id' => $order->id,
                    'type' => CustomerPointTransaction::TYPE_EARN,
                    'points' => $earned,
                    'balance_after' => $customer->points_balance,
                    'amount' => (float) $order->total,
                    'note' => 'Tích điểm đơn '.$order->code,
                    'created_by' => auth()->id(),
                ]);
            }

            $customer->total_spent = (float) $customer->total_spent + (float) $order->total;
            $customer->total_orders = (int) $customer->total_orders + 1;
            $customer->last_order_at = $order->checked_out_at ?? now();
            $customer->tier = Customer::tierForSpent((float) $customer->total_spent);
            $customer->save();

            $order->points_earned = $earned;
            $order->loyalty_settled_at = now();
            $order->save();

            return [
                'earned' => $earned,
                'redeemed' => $redeemed,
                'balance' => (int) $customer->points_balance,
                'customer' => $customer,
            ];
        });
    }

    /** Điều chỉnh điểm thủ công (quản lý). $points có thể âm. */
    public function adjust(Customer $customer, int $points, ?string $note = null): CustomerPointTransaction
    {
        return DB::transaction(function () use ($customer, $points, $note) {
            /** @var Customer $customer */
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if ($points === 0) {
                throw ValidationException::withMessages(['points' => 'Số điểm điều chỉnh phải khác 0.']);
            }

            $balance = (int) $customer->points_balance + $points;

            if ($balance < 0) {
                throw ValidationException::withMessages(['points' => 'Số dư điểm không được âm.']);
            }

            $customer->points_balance = $balance;
            $customer->save();

            return CustomerPointTransaction::query()->create([
                'customer_id' => $customer->id,
                'type' => CustomerPointTransaction::TYPE_ADJUST,
                'points' => $points,
                'balance_after' => $balance,
                'amount' => 0,
                'note' => $note ?: 'Điều chỉnh thủ công',
                'created_by' => auth()->id(),
            ]);
        });
    }

    /**
     * Hoàn / thu hồi điểm khi duyệt một yêu cầu hoàn tiền.
     *
     * Quy tắc: hoàn tiền một phần hay toàn phần đều tính theo tỷ lệ đã hoàn trên
     * tổng đơn. Khách được trả lại điểm đã dùng và bị thu hồi điểm đã tích tương
     * ứng. Số đã xử lý cho các lần hoàn trước được đọc từ sổ cái nên không trùng.
     *
     * @return array{restored: int, reversed: int, shortfall: int, balance: int, customer: ?Customer}
     */
    public function applyRefund(OrderRefund $refund): array
    {
        return DB::transaction(function () use ($refund) {
            /** @var OrderRefund $refund */
            $refund = OrderRefund::query()->lockForUpdate()->findOrFail($refund->id);

            if ($refund->loyalty_applied_at) {
                $order = Order::query()->find($refund->order_id);
                $customer = $order?->customer_id ? Customer::query()->find($order->customer_id) : null;

                return [
                    'restored' => (int) $refund->points_restored,
                    'reversed' => (int) $refund->points_reversed,
                    'shortfall' => 0,
                    'balance' => (int) ($customer->points_balance ?? 0),
                    'customer' => $customer,
                ];
            }

            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($refund->order_id);

            $customer = $order->customer_id
                ? Customer::query()->lockForUpdate()->find($order->customer_id)
                : null;

            if (! $customer) {
                $refund->update(['loyalty_applied_at' => now()]);

                return ['restored' => 0, 'reversed' => 0, 'shortfall' => 0, 'balance' => 0, 'customer' => null];
            }

            $total = (float) $order->total;
            $refundedAfter = min($total, max(0, (float) $order->refunded_amount));
            $ratio = $total > 0 ? min(1, $refundedAfter / $total) : 1;

            $targetRestored = (int) round((int) $order->points_redeemed * $ratio);
            $targetReversed = (int) round((int) $order->points_earned * $ratio);

            $applied = CustomerPointTransaction::query()
                ->where('order_id', $order->id)
                ->where('type', CustomerPointTransaction::TYPE_REFUND)
                ->get(['points']);

            $doneRestored = (int) $applied->where('points', '>', 0)->sum('points');
            $doneReversed = (int) abs($applied->where('points', '<', 0)->sum('points'));

            $deltaRestore = max(0, $targetRestored - $doneRestored);
            $wantedReverse = max(0, $targetReversed - $doneReversed);

            $balance = (int) $customer->points_balance;

            if ($deltaRestore > 0) {
                $balance += $deltaRestore;

                CustomerPointTransaction::query()->create([
                    'customer_id' => $customer->id,
                    'order_id' => $order->id,
                    'order_refund_id' => $refund->id,
                    'type' => CustomerPointTransaction::TYPE_REFUND,
                    'points' => $deltaRestore,
                    'balance_after' => $balance,
                    'amount' => (float) $refund->amount,
                    'note' => 'Hoàn lại điểm đã dùng khi hoàn tiền '.$refund->code,
                    'created_by' => auth()->id(),
                ]);
            }

            $reversed = min($wantedReverse, max(0, $balance));
            $shortfall = $wantedReverse - $reversed;

            if ($reversed > 0) {
                $balance -= $reversed;

                CustomerPointTransaction::query()->create([
                    'customer_id' => $customer->id,
                    'order_id' => $order->id,
                    'order_refund_id' => $refund->id,
                    'type' => CustomerPointTransaction::TYPE_REFUND,
                    'points' => -$reversed,
                    'balance_after' => $balance,
                    'amount' => (float) $refund->amount,
                    'note' => 'Thu hồi điểm đã tích khi hoàn tiền '.$refund->code
                        .($shortfall > 0 ? ' (thiếu '.$shortfall.' điểm do khách đã dùng)' : ''),
                    'created_by' => auth()->id(),
                ]);
            }

            $customer->points_balance = $balance;
            $customer->total_spent = max(0, (float) $customer->total_spent - (float) $refund->amount);
            $customer->tier = Customer::tierForSpent((float) $customer->total_spent);
            $customer->save();

            $refund->update([
                'points_restored' => (int) $refund->points_restored + $deltaRestore,
                'points_reversed' => (int) $refund->points_reversed + $reversed,
                'loyalty_applied_at' => now(),
            ]);

            return [
                'restored' => $deltaRestore,
                'reversed' => $reversed,
                'shortfall' => $shortfall,
                'balance' => $balance,
                'customer' => $customer,
            ];
        });
    }

    /** Số tháng không phát sinh mua hàng thì điểm hết hạn; 0 = tắt. */
    public static function expiryMonths(): int
    {
        if (! config('loyalty.expiry.enabled', true)) {
            return 0;
        }

        return max(0, (int) config('loyalty.expiry.months', 12));
    }

    /** Thời điểm điểm hiện tại sẽ hết hạn (null nếu không áp dụng). */
    public static function expiryFor(Customer $customer): ?Carbon
    {
        $months = static::expiryMonths();

        if ($months <= 0 || (int) $customer->points_balance <= 0) {
            return null;
        }

        $base = $customer->last_order_at ?? $customer->created_at;

        return $base?->copy()->addMonths($months);
    }

    /** Dữ liệu điểm gửi kèm payload đơn cho POS. */
    public function summaryForOrder(Order $order): array
    {
        $customer = $order->customer_id ? Customer::query()->find($order->customer_id) : null;

        return [
            'customer' => $customer ? [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'tier' => $customer->tier,
                'tier_label' => $customer->tier_label,
                'tier_icon' => $customer->tier_icon,
                'tier_color' => $customer->tier_color,
                'points_balance' => (int) $customer->points_balance,
                'points_value_text' => vnd($customer->points_value),
                'total_orders' => (int) $customer->total_orders,
                'total_spent_text' => vnd($customer->total_spent),
                'max_redeemable' => $this->maxRedeemable($order, $customer),
            ] : null,
            'points_redeemed' => (int) $order->points_redeemed,
            'points_earned' => (int) $order->points_earned,
            'points_value' => static::pointValue(),
            'min_redeem' => static::minRedeem(),
            'max_percent' => static::maxPercent(),
            'preview_earn' => $customer
                ? static::pointsForAmount((float) $order->total, $customer->tier)
                : static::pointsForAmount((float) $order->total),
        ];
    }
}
