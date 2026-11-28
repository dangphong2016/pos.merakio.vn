<?php

namespace App\Console\Commands;

use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerPointTransaction;
use App\Modules\Customer\Support\LoyaltyService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Đưa điểm của khách không phát sinh mua hàng về 0 sau N tháng.
 *
 * Chính sách: mốc tính là lần mua gần nhất (last_order_at), chưa từng mua thì
 * dùng ngày tạo hồ sơ. Quá hạn thì toàn bộ số dư điểm bị trừ và ghi một giao
 * dịch "expire" để còn dấu vết trên lịch sử điểm.
 */
class ExpireLoyaltyPoints extends Command
{
    protected $signature = 'loyalty:expire-points
        {--dry-run : Chỉ báo cáo, không trừ điểm}
        {--months= : Ghi đè số tháng hết hạn (mặc định lấy config/loyalty.php)}';

    protected $description = 'Hết hạn điểm của khách không mua hàng trong N tháng';

    public function handle(): int
    {
        $months = $this->option('months') !== null
            ? max(0, (int) $this->option('months'))
            : LoyaltyService::expiryMonths();

        if ($months <= 0) {
            $this->warn('Chính sách hết hạn điểm đang tắt (loyalty.expiry.enabled=false / months=0).');

            return self::SUCCESS;
        }

        $cutoff = now()->subMonths($months);

        $query = Customer::query()
            ->where('points_balance', '>', 0)
            ->where(function ($q) use ($cutoff) {
                $q->where('last_order_at', '<', $cutoff)
                    ->orWhere(function ($q2) use ($cutoff) {
                        $q2->whereNull('last_order_at')->where('created_at', '<', $cutoff);
                    });
            });

        $count = (clone $query)->count();
        $points = (int) (clone $query)->sum('points_balance');

        if ($count === 0) {
            $this->info('Không có điểm nào cần hết hạn.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->line(sprintf(
                'DRY RUN — %d khách · %s điểm sẽ bị đưa về 0 (mốc trước %s).',
                $count,
                number_format($points, 0, ',', '.'),
                $cutoff->format('d/m/Y H:i'),
            ));

            return self::SUCCESS;
        }

        $expiredCustomers = 0;
        $expiredPoints = 0;

        DB::transaction(function () use ($query, $cutoff, &$expiredCustomers, &$expiredPoints) {
            $query->select('id')->chunkById(200, function ($customers) use ($cutoff, &$expiredCustomers, &$expiredPoints) {
                foreach ($customers as $row) {
                    /** @var Customer $customer */
                    $customer = Customer::query()->lockForUpdate()->find($row->id);

                    if (! $customer || (int) $customer->points_balance <= 0) {
                        continue;
                    }

                    $base = $customer->last_order_at ?? $customer->created_at;

                    if (! $base || $base->greaterThanOrEqualTo($cutoff)) {
                        continue;
                    }

                    $balance = (int) $customer->points_balance;

                    CustomerPointTransaction::query()->create([
                        'customer_id' => $customer->id,
                        'type' => CustomerPointTransaction::TYPE_EXPIRE,
                        'points' => -$balance,
                        'balance_after' => 0,
                        'amount' => $balance * (float) config('loyalty.redeem.point_value', 1000),
                        'note' => 'Hết hạn điểm do không mua hàng '.$this->monthsLabel($base, $cutoff),
                        'created_by' => null,
                    ]);

                    $customer->points_balance = 0;
                    $customer->save();

                    $expiredCustomers++;
                    $expiredPoints += $balance;
                }
            });
        });

        $this->info(sprintf(
            'Đã hết hạn điểm của %d khách · %s điểm.',
            $expiredCustomers,
            number_format($expiredPoints, 0, ',', '.'),
        ));

        return self::SUCCESS;
    }

    private function monthsLabel($base, $cutoff): string
    {
        return 'từ '.$base->format('d/m/Y').' (trước '.$cutoff->format('d/m/Y').')';
    }
}
