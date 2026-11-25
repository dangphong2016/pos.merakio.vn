<?php

namespace App\Modules\Order\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    public const TYPE_DINE_IN = 'dine_in';

    public const TYPE_TAKEAWAY = 'takeaway';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** Orders that still occupy a table / are being edited. */
    public const OPEN_STATUSES = [self::STATUS_DRAFT, self::STATUS_PENDING];

    protected $fillable = [
        'code', 'type', 'dining_table_id', 'status',
        'subtotal', 'discount_amount', 'total',
        'customer_name', 'customer_phone', 'note',
        'payment_method', 'paid_amount', 'change_amount',
        'created_by', 'shift_id', 'checked_out_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'checked_out_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Shift\Models\Shift::class);
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isTakeaway(): bool
    {
        return $this->type === self::TYPE_TAKEAWAY;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Chưa gửi bếp',
            self::STATUS_PENDING => 'Đang phục vụ',
            self::STATUS_COMPLETED => 'Đã thanh toán',
            self::STATUS_CANCELLED => 'Đã hủy',
            default => $this->status,
        };
    }

    public function getItemCountAttribute(): float
    {
        return (float) $this->items->sum('quantity');
    }

    /**
     * Recalculate totals from the current items.
     */
    public function recalculate(): self
    {
        $subtotal = (float) $this->items()->sum('line_total');
        $this->subtotal = $subtotal;
        $this->total = max(0, $subtotal - (float) $this->discount_amount);

        return $this;
    }

    /**
     * Generate a readable daily order code, e.g. POS-241124-0007.
     */
    public static function generateCode(): string
    {
        $prefix = 'POS-'.now()->format('ymd').'-';
        $lockName = 'pos_order_code_'.now()->format('ymd');
        $locked = false;

        try {
            // Hai quầy bấm cùng lúc có thể đọc cùng số cuối và sinh trùng mã,
            // làm hỏng unique index. Khóa advisory của MySQL tuần tự hóa việc sinh mã.
            if (DB::connection()->getDriverName() === 'mysql') {
                $acquired = DB::selectOne('SELECT GET_LOCK(?, 3) AS acquired', [$lockName]);
                $locked = (int) ($acquired->acquired ?? 0) === 1;
            }

            $lastToday = static::query()
                ->where('code', 'like', $prefix.'%')
                ->orderByDesc('code')
                ->value('code');

            $next = $lastToday ? ((int) substr($lastToday, -4)) + 1 : 1;
        } finally {
            if ($locked) {
                DB::select('SELECT RELEASE_LOCK(?)', [$lockName]);
            }
        }

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Tạo đơn kèm mã, tự sinh lại mã nếu hai request đua nhau trúng cùng mã.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function createWithCode(array $attributes): self
    {
        $attempts = 0;

        while (true) {
            $attempts++;

            try {
                return static::create($attributes + ['code' => static::generateCode()]);
            } catch (QueryException $e) {
                $duplicated = $e->getCode() === '23000'
                    && str_contains($e->getMessage(), 'orders_code_unique');

                if (! $duplicated || $attempts >= 5) {
                    throw $e;
                }

                usleep(50_000);
            }
        }
    }
}
