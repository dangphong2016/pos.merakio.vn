<?php

namespace App\Modules\Shift\Models;

use App\Models\User;
use App\Modules\Order\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Một ca làm việc của nhân viên: mở ca → bán hàng → bàn giao/kiểm đếm → đóng ca → đối soát.
 *
 * @property int $id
 * @property string $code
 * @property int|null $user_id
 * @property string $status
 * @property Carbon|null $opened_at
 * @property Carbon|null $closed_at
 * @property float $opening_cash
 */
class Shift extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    public const RECONCILE_OK = 'ok';

    public const RECONCILE_DISPUTED = 'disputed';

    public const PHASE_OPENING = 'opening';

    public const PHASE_CLOSING = 'closing';

    public const PHASE_HANDOVER = 'handover';

    public const PHASE_SPOT = 'spot';

    /** Mệnh giá tiền VND dùng cho kiểm đếm. */
    public const DENOMINATIONS = [
        500000, 200000, 100000, 50000, 20000, 10000, 5000, 2000, 1000, 500,
    ];

    protected $fillable = [
        'code', 'user_id', 'opened_by', 'closed_by', 'status',
        'opened_at', 'closed_at',
        'opening_cash', 'expected_cash', 'counted_cash', 'difference',
        'cash_revenue', 'transfer_revenue', 'total_revenue', 'discount_total',
        'order_count', 'cancelled_count',
        'opening_note', 'close_note',
        'reconciled_at', 'reconciled_by', 'reconcile_status', 'reconcile_note',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'reconciled_at' => 'datetime',
            'opening_cash' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'difference' => 'decimal:2',
            'cash_revenue' => 'decimal:2',
            'transfer_revenue' => 'decimal:2',
            'total_revenue' => 'decimal:2',
            'discount_total' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function completedOrders(): HasMany
    {
        return $this->orders()->where('status', Order::STATUS_COMPLETED);
    }

    public function cashCounts(): HasMany
    {
        return $this->hasMany(ShiftCashCount::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShiftEvent::class)->orderByDesc('id');
    }

    public function handovers(): HasMany
    {
        return $this->hasMany(ShiftHandover::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    /** Ca đang mở của một nhân viên (nếu có). */
    public static function activeFor(?int $userId): ?self
    {
        if (! $userId) {
            return null;
        }

        return static::query()->open()->where('user_id', $userId)->latest('id')->first();
    }

    /** Tất cả ca đang mở (nhiều nhân viên có thể mở ca song song). */
    public static function activeShifts()
    {
        return static::query()->open()->with('user:id,name,role')->orderBy('opened_at')->get();
    }

    /** Số liệu doanh thu tính trực tiếp từ đơn hàng của ca. */
    public function liveSummary(): array
    {
        $base = fn () => $this->completedOrders();

        $cash = (float) (clone $base())->where('payment_method', 'cash')->sum('total');
        $transfer = (float) (clone $base())->where('payment_method', 'transfer')->sum('total');

        return [
            'cash_revenue' => $cash,
            'transfer_revenue' => $transfer,
            'total_revenue' => $cash + $transfer,
            'discount_total' => (float) (clone $base())->sum('discount_amount'),
            'order_count' => (int) (clone $base())->count(),
            'cancelled_count' => (int) $this->orders()->where('status', Order::STATUS_CANCELLED)->count(),
            'open_count' => (int) $this->orders()->open()->count(),
            'expected_cash' => (float) $this->opening_cash + $cash,
        ];
    }

    /** Số liệu hiển thị: ưu tiên bản chốt khi ca đã đóng, ngược lại tính trực tiếp. */
    public function summary(): array
    {
        if ($this->isClosed()) {
            return [
                'cash_revenue' => (float) $this->cash_revenue,
                'transfer_revenue' => (float) $this->transfer_revenue,
                'total_revenue' => (float) $this->total_revenue,
                'discount_total' => (float) $this->discount_total,
                'order_count' => (int) $this->order_count,
                'cancelled_count' => (int) $this->cancelled_count,
                'open_count' => 0,
                'expected_cash' => (float) $this->expected_cash,
            ];
        }

        return $this->liveSummary();
    }

    public function expectedCash(): float
    {
        return $this->summary()['expected_cash'];
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->isOpen() ? 'Đang mở' : 'Đã đóng';
    }

    public function getReconcileLabelAttribute(): string
    {
        return match ($this->reconcile_status) {
            self::RECONCILE_OK => 'Đã đối soát',
            self::RECONCILE_DISPUTED => 'Có chênh lệch',
            default => 'Chờ đối soát',
        };
    }

    /** Thời lượng ca, dạng "2g 15p". */
    public function getDurationLabelAttribute(): string
    {
        if (! $this->opened_at) {
            return '—';
        }

        $end = $this->closed_at ?? now();
        $minutes = max(0, (int) $this->opened_at->diffInMinutes($end));
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        return $hours > 0 ? "{$hours}g {$mins}p" : "{$mins}p";
    }

    public static function generateCode(): string
    {
        $prefix = 'CA-'.now()->format('ymd').'-';
        $lastToday = static::where('code', 'like', $prefix.'%')->orderByDesc('id')->value('code');
        $next = $lastToday ? ((int) substr($lastToday, -3)) + 1 : 1;

        return $prefix.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    public function addEvent(string $type, string $description, array $meta = [], ?int $userId = null): ShiftEvent
    {
        return $this->events()->create([
            'user_id' => $userId ?? auth()->id(),
            'type' => $type,
            'description' => $description,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
