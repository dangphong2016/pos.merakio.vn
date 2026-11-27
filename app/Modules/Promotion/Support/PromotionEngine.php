<?php

namespace App\Modules\Promotion\Support;

use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionUsage;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Tính và áp dụng khuyến mãi cho một đơn POS.
 *
 * Toàn bộ mức giảm được tính ở server từ dữ liệu đơn hiện tại, client chỉ
 * gửi lên mã khuyến mãi cần áp dụng. Nhờ vậy sửa giá trên trình duyệt
 * không làm thay đổi số tiền khách phải trả.
 */
class PromotionEngine
{
    /**
     * Danh sách khuyến mãi đang phát hành kèm kết quả tính cho đơn này.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function options(Order $order): Collection
    {
        return Promotion::query()
            ->with(['items:id,promotion_id,product_id,quantity'])
            ->where('status', Promotion::STATUS_ACTIVE)
            ->orderByDesc('priority')
            ->orderBy('name')
            ->get()
            ->map(function (Promotion $promotion) use ($order) {
                $result = $this->evaluate($promotion, $order);

                return [
                    'id' => $promotion->id,
                    'code' => $promotion->code,
                    'name' => $promotion->name,
                    'description' => $promotion->description,
                    'type' => $promotion->type,
                    'type_label' => $promotion->type_label,
                    'type_icon' => $promotion->type_meta['icon'],
                    'headline' => $promotion->discount_headline,
                    'conditions' => $promotion->condition_labels,
                    'schedule' => $promotion->schedule_label,
                    'time_window' => $promotion->time_window_label,
                    'weekdays' => $promotion->weekdays_label,
                    'applicable' => $result['ok'],
                    'reason' => $result['reason'],
                    'discount' => (float) $result['discount'],
                    'discount_text' => vnd($result['discount']),
                    'applied' => (int) $order->promotion_id === (int) $promotion->id,
                ];
            })
            ->sortByDesc(fn (array $row) => ($row['applicable'] ? 1_000_000_000 : 0) + $row['discount'])
            ->values();
    }

    /**
     * Tính mức giảm của một khuyến mãi cho đơn.
     *
     * @return array{ok: bool, discount: float, reason: string|null}
     */
    public function evaluate(Promotion $promotion, Order $order): array
    {
        /** @var Collection<int, OrderItem> $items */
        $items = $order->items()->get();
        $subtotal = (float) $items->sum('line_total');

        if (! $this->withinDates($promotion)) {
            return $this->miss('Ngoài thời gian áp dụng');
        }

        if ($promotion->usage_limit !== null && (int) $promotion->used_count >= (int) $promotion->usage_limit) {
            return $this->miss('Đã hết lượt sử dụng');
        }

        if ($items->isEmpty() || $subtotal <= 0) {
            return $this->miss('Đơn chưa có món');
        }

        if ($promotion->type === Promotion::TYPE_HAPPY) {
            if (! $this->withinWeekdays($promotion)) {
                return $this->miss('Hôm nay không thuộc ngày áp dụng');
            }

            if (! $this->withinHappyWindow($promotion)) {
                return $this->miss('Ngoài khung giờ '.($promotion->time_window_label ?? 'áp dụng'));
            }
        }

        $minOrder = (float) $promotion->min_order_amount;
        if ($minOrder > 0 && $subtotal < $minOrder) {
            return $this->miss('Đơn tối thiểu '.vnd($minOrder));
        }

        if ($promotion->per_customer_limit) {
            $phone = $this->normalizePhone($order->customer_phone);

            if ($phone === '') {
                return $this->miss('Cần nhập SĐT khách để giới hạn '.$promotion->per_customer_limit.' lượt');
            }

            $used = PromotionUsage::query()
                ->where('promotion_id', $promotion->id)
                ->where('customer_phone', $phone)
                ->when($order->exists, fn ($query) => $query->where('order_id', '!=', $order->id))
                ->count();

            if ($used >= (int) $promotion->per_customer_limit) {
                return $this->miss('Khách đã dùng đủ '.$promotion->per_customer_limit.' lượt');
            }
        }

        if ($promotion->type === Promotion::TYPE_COMBO) {
            return $this->evaluateCombo($promotion, $items);
        }

        $eligible = $this->eligibleLines($promotion, $items);
        $eligibleTotal = (float) $eligible->sum('line_total');

        if ($eligibleTotal <= 0) {
            return $this->miss('Đơn chưa có món thuộc chương trình');
        }

        $percent = (float) $promotion->discount_percent;

        if ($percent <= 0) {
            return $this->miss('Chương trình chưa có mức giảm');
        }

        $discount = $eligibleTotal * $percent / 100;
        $cap = (float) $promotion->max_discount_amount;

        if ($cap > 0) {
            $discount = min($discount, $cap);
        }

        $discount = $this->roundMoney($discount);

        if ($discount <= 0) {
            return $this->miss('Không có mức giảm hợp lệ');
        }

        return ['ok' => true, 'discount' => $discount, 'reason' => null];
    }

    /**
     * Đồng bộ lại khuyến mãi đã gắn khi đơn thay đổi món.
     *
     * Trả về thông báo nếu khuyến mãi bị bỏ (hết điều kiện) để POS hiển thị.
     */
    public function sync(Order $order, bool $persist = true): ?string
    {
        if (! $order->promotion_id) {
            return null;
        }

        $promotion = Promotion::with('items')->find($order->promotion_id);

        if (! $promotion) {
            $this->clear($order);

            if ($persist) {
                $order->save();
            }

            return 'Chương trình khuyến mãi không còn tồn tại, đã bỏ khỏi đơn.';
        }

        $result = $this->evaluate($promotion, $order);

        if (! $result['ok']) {
            $this->clear($order);

            if ($persist) {
                $order->save();
            }

            return 'Đã bỏ khuyến mãi '.$promotion->code.': '.$result['reason'].'.';
        }

        if (abs((float) $order->promotion_discount - $result['discount']) > 0.001) {
            $order->promotion_discount = $result['discount'];

            if ($persist) {
                $order->save();
            }
        }

        return null;
    }

    /**
     * Gắn khuyến mãi vào đơn (không kiểm tra quyền, controller lo phần đó).
     *
     * @return array{ok: bool, discount: float, reason: string|null}
     */
    public function apply(Order $order, Promotion $promotion): array
    {
        $promotion->loadMissing('items');
        $result = $this->evaluate($promotion, $order);

        if (! $result['ok']) {
            return $result;
        }

        $order->forceFill([
            'promotion_id' => $promotion->id,
            'promotion_code' => $promotion->code,
            'promotion_name' => $promotion->name,
            'promotion_discount' => $result['discount'],
        ])->save();

        $order->recalculate()->save();

        return $result;
    }

    public function clear(Order $order): void
    {
        $order->forceFill([
            'promotion_id' => null,
            'promotion_code' => null,
            'promotion_name' => null,
            'promotion_discount' => 0,
        ]);
    }

    /**
     * Ghi nhận lượt dùng khi thanh toán. Phải gọi trong transaction đã khoá đơn.
     */
    public function consume(Order $order): void
    {
        if (! $order->promotion_id) {
            return;
        }

        /** @var Promotion|null $promotion */
        $promotion = Promotion::query()->lockForUpdate()->find($order->promotion_id);

        if (! $promotion) {
            $this->clear($order);

            return;
        }

        $result = $this->evaluate($promotion, $order);

        if (! $result['ok']) {
            throw ValidationException::withMessages([
                'promotion' => 'Khuyến mãi '.$promotion->code.' không còn hiệu lực: '.$result['reason'].'.',
            ]);
        }

        if ($promotion->usage_limit !== null && (int) $promotion->used_count >= (int) $promotion->usage_limit) {
            throw ValidationException::withMessages([
                'promotion' => 'Khuyến mãi '.$promotion->code.' đã hết lượt sử dụng.',
            ]);
        }

        $promotion->increment('used_count');

        PromotionUsage::updateOrCreate(
            ['order_id' => $order->id],
            [
                'promotion_id' => $promotion->id,
                'customer_phone' => $this->normalizePhone($order->customer_phone) ?: null,
                'discount_amount' => $result['discount'],
            ],
        );

        $order->promotion_discount = $result['discount'];
    }

    /* --------------------------------------------------------- Internals */

    /** @param Collection<int, OrderItem> $items */
    private function eligibleLines(Promotion $promotion, Collection $items): Collection
    {
        if ($promotion->applies_to !== 'product') {
            return $items;
        }

        $productIds = $promotion->items->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $items
            ->filter(fn (OrderItem $item) => in_array((int) $item->product_id, $productIds, true))
            ->values();
    }

    /**
     * Combo: đơn phải có đủ từng món với số lượng yêu cầu; giảm bằng
     * giá lẻ của nhóm món trừ giá combo.
     *
     * @param  Collection<int, OrderItem>  $items
     * @return array{ok: bool, discount: float, reason: string|null}
     */
    private function evaluateCombo(Promotion $promotion, Collection $items): array
    {
        $required = $promotion->items
            ->groupBy('product_id')
            ->map(fn (Collection $rows) => (int) $rows->sum('quantity'));

        if ($required->isEmpty()) {
            return $this->miss('Combo chưa chọn món');
        }

        $comboPrice = (float) $promotion->combo_price;

        if ($comboPrice <= 0) {
            return $this->miss('Combo chưa có giá bán');
        }

        $retail = 0.0;

        foreach ($required as $productId => $quantity) {
            $need = (float) $quantity;

            $lines = $items
                ->where('product_id', (int) $productId)
                ->sortBy(fn (OrderItem $item) => (float) $item->unit_price);

            foreach ($lines as $line) {
                if ($need <= 0.0001) {
                    break;
                }

                $take = min($need, (float) $line->quantity);
                $retail += $take * (float) $line->unit_price;
                $need -= $take;
            }

            if ($need > 0.0001) {
                return $this->miss('Đơn chưa đủ món cho combo');
            }
        }

        $discount = $this->roundMoney($retail - $comboPrice);

        if ($discount <= 0) {
            return $this->miss('Giá combo không thấp hơn giá lẻ');
        }

        return ['ok' => true, 'discount' => $discount, 'reason' => null];
    }

    private function withinDates(Promotion $promotion): bool
    {
        $now = now();

        if ($promotion->starts_at && $promotion->starts_at->copy()->startOfDay()->gt($now)) {
            return false;
        }

        if ($promotion->ends_at && $promotion->ends_at->copy()->endOfDay()->lt($now)) {
            return false;
        }

        return true;
    }

    private function withinWeekdays(Promotion $promotion): bool
    {
        $days = $promotion->weekday_values;

        if ($days === []) {
            return true;
        }

        return in_array((int) now()->dayOfWeekIso, $days, true);
    }

    private function withinHappyWindow(Promotion $promotion): bool
    {
        if (! $promotion->happy_start_time || ! $promotion->happy_end_time) {
            return false;
        }

        $start = substr($promotion->happy_start_time, 0, 5);
        $end = substr($promotion->happy_end_time, 0, 5);
        $now = now()->format('H:i');

        return $start <= $end
            ? ($now >= $start && $now < $end)
            : ($now >= $start || $now < $end);
    }

    private function normalizePhone(?string $phone): string
    {
        return preg_replace('/\D+/', '', (string) $phone) ?? '';
    }

    private function roundMoney(float $amount): float
    {
        return (float) (round($amount / 100) * 100);
    }

    /** @return array{ok: false, discount: 0.0, reason: string} */
    private function miss(string $reason): array
    {
        return ['ok' => false, 'discount' => 0.0, 'reason' => $reason];
    }
}
