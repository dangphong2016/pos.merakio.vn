<?php

namespace App\Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderItem extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_MAKING = 'making';

    public const STATUS_READY = 'ready';

    public const STATUS_SERVED = 'served';

    public const KITCHEN_STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_MAKING,
        self::STATUS_READY,
    ];

    protected $fillable = [
        'order_id', 'product_id', 'product_variant_id',
        'name', 'unit_price', 'quantity', 'line_total', 'note', 'modifiers_key',
        'status', 'sent_to_kitchen_at', 'started_at', 'ready_at', 'served_at',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'quantity' => 'decimal:2',
            'line_total' => 'decimal:2',
            'sent_to_kitchen_at' => 'datetime',
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
            'served_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        // Sản phẩm có thể đã được lưu trữ (soft delete) nhưng lịch sử đơn
        // hàng vẫn phải tra cứu được.
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    public function modifiers(): HasMany
    {
        return $this->hasMany(OrderItemModifier::class);
    }

    public function recalcLine(): self
    {
        $this->line_total = (float) $this->unit_price * (float) $this->quantity;

        return $this;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_QUEUED => 'Chờ pha',
            self::STATUS_MAKING => 'Đang pha',
            self::STATUS_READY => 'Xong',
            self::STATUS_SERVED => 'Đã phục vụ',
            default => $this->status,
        };
    }

    public function isSentToKitchen(): bool
    {
        return $this->sent_to_kitchen_at !== null;
    }
}
