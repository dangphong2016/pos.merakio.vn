<?php

namespace App\Modules\Customer\Models;

use App\Modules\Order\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'code', 'name', 'phone', 'email', 'birthday', 'address',
        'tier', 'points_balance', 'total_spent', 'total_orders', 'last_order_at',
        'note', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'points_balance' => 'integer',
            'total_spent' => 'decimal:2',
            'total_orders' => 'integer',
            'last_order_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function pointTransactions(): HasMany
    {
        return $this->hasMany(CustomerPointTransaction::class)->latest('id');
    }

    /** @return array{label: string, icon: string, color: string, min_spent: int, multiplier: float} */
    public static function tierConfig(?string $tier): array
    {
        $tiers = config('loyalty.tiers', []);

        return $tiers[$tier] ?? ($tiers['new'] ?? [
            'label' => 'Mới', 'icon' => 'bi-person', 'color' => '#6b7280',
            'min_spent' => 0, 'multiplier' => 1.0,
        ]);
    }

    public static function tierForSpent(float $spent): string
    {
        $result = 'new';

        foreach (config('loyalty.tiers', []) as $key => $tier) {
            if ($spent >= (float) ($tier['min_spent'] ?? 0)) {
                $result = $key;
            }
        }

        return $result;
    }

    public function getTierLabelAttribute(): string
    {
        return self::tierConfig($this->tier)['label'];
    }

    public function getTierIconAttribute(): string
    {
        return self::tierConfig($this->tier)['icon'];
    }

    public function getTierColorAttribute(): string
    {
        return self::tierConfig($this->tier)['color'];
    }

    /** Hạng kế tiếp + số tiền còn thiếu để lên hạng (null nếu đã cao nhất). */
    public function getNextTierAttribute(): ?array
    {
        $tiers = config('loyalty.tiers', []);
        $found = false;

        foreach ($tiers as $key => $tier) {
            if ($found) {
                return [
                    'key' => $key,
                    'label' => $tier['label'],
                    'icon' => $tier['icon'] ?? 'bi-award',
                    'min_spent' => (float) $tier['min_spent'],
                    'missing' => max(0, (float) $tier['min_spent'] - (float) $this->total_spent),
                ];
            }

            if ($key === $this->tier) {
                $found = true;
            }
        }

        return null;
    }

    /** Tiến độ (0-100) tới hạng kế tiếp, dùng cho thanh tiến trình ở trang chi tiết. */
    public function getTierProgressAttribute(): int
    {
        $next = $this->next_tier;

        if (! $next) {
            return 100;
        }

        $currentMin = (float) self::tierConfig($this->tier)['min_spent'];
        $span = $next['min_spent'] - $currentMin;

        if ($span <= 0) {
            return 100;
        }

        return (int) max(0, min(100, round((((float) $this->total_spent - $currentMin) / $span) * 100)));
    }

    public function getPointsValueAttribute(): float
    {
        return (float) $this->points_balance * (float) config('loyalty.redeem.point_value', 1000);
    }

    /** Ngày điểm hiện tại sẽ hết hạn do không mua hàng (null nếu đang tắt/tắt hạn mức). */
    public function getPointsExpireAtAttribute(): ?\Illuminate\Support\Carbon
    {
        return \App\Modules\Customer\Support\LoyaltyService::expiryFor($this);
    }

    public function getMaskedPhoneAttribute(): string
    {
        $phone = (string) $this->phone;

        return strlen($phone) >= 7
            ? substr($phone, 0, 3).'***'.substr($phone, -3)
            : $phone;
    }
}
