<?php

namespace App\Modules\Promotion\Models;

use App\Modules\Order\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lượt sử dụng khuyến mãi của một đơn đã thanh toán.
 *
 * Dùng để chặn giới hạn lượt/khách và đối soát doanh thu khuyến mãi.
 */
class PromotionUsage extends Model
{
    protected $table = 'promotion_usages';

    protected $fillable = [
        'promotion_id', 'order_id', 'customer_phone', 'discount_amount',
    ];

    protected function casts(): array
    {
        return ['discount_amount' => 'decimal:2'];
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
