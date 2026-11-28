<?php

namespace App\Console\Commands;

use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerPointTransaction;
use App\Modules\Customer\Support\LoyaltyService;
use App\Modules\Order\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Gắn hồ sơ khách hàng thân thiết cho các đơn cũ (trước khi có tính năng tích điểm).
 *
 * - Tạo / tìm khách theo SĐT đã chuẩn hoá và gắn orders.customer_id.
 * - Tính lại total_spent, total_orders, last_order_at, hạng thành viên từ các đơn
 *   đã thanh toán (completed).
 * - Mặc định KHÔNG cộng điểm cho đơn cũ để tránh phát sinh dư nợ điểm ngoài ý muốn.
 *   Dùng --with-points nếu muốn tích điểm hồi tố (idempotent theo order_id + type).
 */
class BackfillLoyaltyCustomers extends Command
{
    protected $signature = 'loyalty:backfill
        {--dry-run : Chỉ báo cáo số liệu, không ghi vào DB}
        {--with-points : Cộng điểm hồi tố cho các đơn đã thanh toán}';

    protected $description = 'Gắn hồ sơ khách hàng thân thiết và tính lại tổng chi tiêu cho đơn cũ';

    public function handle(LoyaltyService $loyalty): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $withPoints = (bool) $this->option('with-points');

        $orders = Order::query()
            ->whereNotNull('customer_phone')
            ->where('customer_phone', '<>', '')
            ->orderBy('id')
            ->get(['id', 'customer_id', 'customer_name', 'customer_phone', 'status', 'total', 'checked_out_at']);

        if ($orders->isEmpty()) {
            $this->info('Không có đơn nào có số điện thoại.');

            return self::SUCCESS;
        }

        $missing = $orders->filter(fn (Order $order) => ! $order->customer_id);
        $phones = $orders->map(fn (Order $order) => LoyaltyService::normalizePhone($order->customer_phone))
            ->filter()
            ->unique();

        $this->line(sprintf(
            'Đơn có SĐT: %d · chưa gắn khách: %d · SĐT khác nhau: %d',
            $orders->count(),
            $missing->count(),
            $phones->count(),
        ));

        if ($dryRun) {
            $this->warn('DRY RUN — không ghi gì vào DB.');

            return self::SUCCESS;
        }

        $result = DB::transaction(function () use ($orders, $loyalty, $withPoints) {
            $touched = [];
            $linked = 0;

            foreach ($orders as $order) {
                $customer = $loyalty->findOrCreate($order->customer_name, $order->customer_phone);

                if (! $customer) {
                    continue;
                }

                $touched[$customer->id] = true;

                if ((int) $order->customer_id !== (int) $customer->id) {
                    Order::query()->whereKey($order->id)->update(['customer_id' => $customer->id]);
                    $linked++;
                }
            }

            $pointsAdded = 0;
            $customers = Customer::query()->whereIn('id', array_keys($touched))->get();

            foreach ($customers as $customer) {
                $completed = Order::query()
                    ->where('customer_id', $customer->id)
                    ->where('status', Order::STATUS_COMPLETED);

                $totalSpent = (float) (clone $completed)->sum('total');
                $totalOrders = (int) (clone $completed)->count();
                $lastOrderAt = (clone $completed)->max('checked_out_at');

                $customer->total_spent = $totalSpent;
                $customer->total_orders = $totalOrders;
                $customer->last_order_at = $lastOrderAt ? \Illuminate\Support\Carbon::parse($lastOrderAt) : null;
                $customer->tier = Customer::tierForSpent($totalSpent);

                if ($withPoints && $totalOrders > 0) {
                    $earned = 0;
                    $existing = CustomerPointTransaction::query()
                        ->where('type', CustomerPointTransaction::TYPE_EARN)
                        ->whereIn('order_id', (clone $completed)->select('orders.id'))
                        ->pluck('order_id')
                        ->all();
                    $existing = array_flip(array_map('intval', $existing));

                    foreach ((clone $completed)->orderBy('checked_out_at')->orderBy('id')->get(['id', 'code', 'total', 'checked_out_at']) as $order) {
                        if (isset($existing[$order->id])) {
                            continue;
                        }

                        $points = LoyaltyService::pointsForAmount((float) $order->total, $customer->tier);

                        if ($points <= 0) {
                            continue;
                        }

                        $earned += $points;
                        $pointsAdded += $points;

                        CustomerPointTransaction::query()->create([
                            'customer_id' => $customer->id,
                            'order_id' => $order->id,
                            'type' => CustomerPointTransaction::TYPE_EARN,
                            'points' => $points,
                            'balance_after' => (int) $customer->points_balance + $earned,
                            'amount' => (float) $order->total,
                            'note' => 'Tích điểm hồi tố đơn '.$order->code,
                            'created_by' => null,
                        ]);

                        Order::query()->whereKey($order->id)->update(['points_earned' => $points]);
                    }

                    $customer->points_balance = (int) $customer->points_balance + $earned;
                }

                $customer->save();
            }

            return ['linked' => $linked, 'customers' => count($touched), 'points' => $pointsAdded];
        });

        $this->info(sprintf(
            'Đã gắn %d đơn vào %d hồ sơ khách hàng%s.',
            $result['linked'],
            $result['customers'],
            $withPoints ? ' · cộng hồi tố '.number_format($result['points'], 0, ',', '.').' điểm' : '',
        ));

        return self::SUCCESS;
    }
}
