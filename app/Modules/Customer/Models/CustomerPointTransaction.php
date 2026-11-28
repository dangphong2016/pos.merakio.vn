<?php

namespace App\Modules\Customer\Models;

use App\Models\User;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderRefund;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerPointTransaction extends Model
{
    public const TYPE_EARN = 'earn';

    public const TYPE_REDEEM = 'redeem';

    public const TYPE_ADJUST = 'adjust';

    public const TYPE_REFUND = 'refund';

    public const TYPE_EXPIRE = 'expire';

    public const TYPES = [
        self::TYPE_EARN => ['label' => 'Tích điểm', 'icon' => 'bi-plus-circle', 'tone' => 'green'],
        self::TYPE_REDEEM => ['label' => 'Dùng điểm', 'icon' => 'bi-dash-circle', 'tone' => 'amber'],
        self::TYPE_ADJUST => ['label' => 'Điều chỉnh', 'icon' => 'bi-sliders', 'tone' => 'violet'],
        self::TYPE_REFUND => ['label' => 'Hoàn tiền', 'icon' => 'bi-arrow-counterclockwise', 'tone' => 'red'],
        self::TYPE_EXPIRE => ['label' => 'Hết hạn', 'icon' => 'bi-hourglass-bottom', 'tone' => 'red'],
    ];

    protected $fillable = [
        'customer_id', 'order_id', 'order_refund_id', 'type', 'points', 'balance_after',
        'amount', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'balance_after' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(OrderRefund::class, 'order_refund_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type]['label'] ?? $this->type;
    }

    public function getTypeIconAttribute(): string
    {
        return self::TYPES[$this->type]['icon'] ?? 'bi-circle';
    }

    public function getPointsTextAttribute(): string
    {
        return ($this->points >= 0 ? '+' : '−').number_format(abs($this->points), 0, ',', '.');
    }
}
