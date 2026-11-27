<?php

namespace App\Modules\Promotion\Models;

use App\Modules\Order\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Chương trình khuyến mãi dùng cho POS.
 *
 * Bảng `promotions` là nguồn dữ liệu chính, `promotion_items` giữ danh sách
 * món áp dụng cho combo / khuyến mãi theo sản phẩm.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property string|null $description
 * @property string $applies_to
 * @property string|null $discount_percent
 * @property string|null $max_discount_amount
 * @property string $min_order_amount
 * @property string|null $combo_price
 * @property string|null $happy_start_time
 * @property string|null $happy_end_time
 * @property string|null $weekdays
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property int|null $usage_limit
 * @property int $used_count
 * @property int|null $per_customer_limit
 * @property int $priority
 * @property string $status
 * @property string|null $notes
 */
class Promotion extends Model
{
    public const TYPE_VOUCHER = 'voucher_percent';

    public const TYPE_COMBO = 'combo';

    public const TYPE_HAPPY = 'happy_hour';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    public const STATE_DRAFT = 'draft';

    public const STATE_RUNNING = 'running';

    public const STATE_UPCOMING = 'upcoming';

    public const STATE_PAUSED = 'paused';

    public const STATE_EXPIRED = 'expired';

    public const STATE_EXHAUSTED = 'exhausted';

    /**
     * Hình thức khuyến mãi: nhãn, icon và tông màu dùng cho badge.
     *
     * @var array<string, array{label: string, icon: string, tone: string, hint: string}>
     */
    public const TYPES = [
        self::TYPE_VOUCHER => [
            'label' => 'Voucher giảm %',
            'icon' => 'bi-percent',
            'tone' => 'violet',
            'hint' => 'Giảm theo phần trăm giá trị hóa đơn, có thể chặn mức giảm tối đa.',
        ],
        self::TYPE_COMBO => [
            'label' => 'Combo tiết kiệm',
            'icon' => 'bi-box-seam',
            'tone' => 'green',
            'hint' => 'Nhóm món bán chung với một mức giá trọn gói ưu đãi.',
        ],
        self::TYPE_HAPPY => [
            'label' => 'Happy hour',
            'icon' => 'bi-clock-history',
            'tone' => 'amber',
            'hint' => 'Giảm giá theo khung giờ thấp điểm trong những ngày chọn trước.',
        ],
    ];

    /** @var array<string, array{label: string, tone: string, icon: string}> */
    public const STATES = [
        self::STATE_RUNNING => ['label' => 'Đang chạy', 'tone' => 'green', 'icon' => 'bi-broadcast'],
        self::STATE_UPCOMING => ['label' => 'Sắp diễn ra', 'tone' => 'blue', 'icon' => 'bi-calendar-event'],
        self::STATE_DRAFT => ['label' => 'Nháp', 'tone' => 'slate', 'icon' => 'bi-pencil'],
        self::STATE_PAUSED => ['label' => 'Tạm dừng', 'tone' => 'amber', 'icon' => 'bi-pause-circle'],
        self::STATE_EXPIRED => ['label' => 'Đã kết thúc', 'tone' => 'slate', 'icon' => 'bi-flag'],
        self::STATE_EXHAUSTED => ['label' => 'Hết lượt', 'tone' => 'red', 'icon' => 'bi-slash-circle'],
    ];

    /** @var array<int, string> */
    public const WEEKDAYS = [
        1 => 'T2',
        2 => 'T3',
        3 => 'T4',
        4 => 'T5',
        5 => 'T6',
        6 => 'T7',
        7 => 'CN',
    ];

    protected $table = 'promotions';

    protected $fillable = [
        'code', 'name', 'type', 'description', 'applies_to',
        'discount_percent', 'max_discount_amount', 'min_order_amount', 'combo_price',
        'happy_start_time', 'happy_end_time', 'weekdays',
        'starts_at', 'ends_at', 'usage_limit', 'used_count',
        'per_customer_limit', 'priority', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'discount_percent' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'combo_price' => 'decimal:2',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'per_customer_limit' => 'integer',
            'priority' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PromotionItem::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'promotion_items')
            ->withPivot('quantity')
            ->withTimestamps();
    }

    /* -------------------------------------------------------------- Scopes */

    /** @param Builder<Promotion> $query */
    public function scopeSearch(Builder $query, ?string $keyword): Builder
    {
        $keyword = trim((string) $keyword);

        if ($keyword === '') {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $keyword).'%';

        return $query->where(fn (Builder $inner) => $inner
            ->where('code', 'like', $like)
            ->orWhere('name', 'like', $like)
            ->orWhere('description', 'like', $like));
    }

    /** @param Builder<Promotion> $query */
    public function scopeOfType(Builder $query, ?string $type): Builder
    {
        return $type && array_key_exists($type, self::TYPES)
            ? $query->where('type', $type)
            : $query;
    }

    /** @param Builder<Promotion> $query */
    public function scopeOfState(Builder $query, ?string $state): Builder
    {
        $today = now()->toDateString();

        return match ($state) {
            self::STATE_DRAFT => $query->where('status', self::STATUS_DRAFT),
            self::STATE_PAUSED => $query->where('status', self::STATUS_PAUSED),
            self::STATE_RUNNING => $query
                ->where('status', self::STATUS_ACTIVE)
                ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhereDate('starts_at', '<=', $today))
                ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', $today))
                ->where(fn (Builder $q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit')),
            self::STATE_UPCOMING => $query
                ->where('status', self::STATUS_ACTIVE)
                ->whereNotNull('starts_at')
                ->whereDate('starts_at', '>', $today),
            self::STATE_EXPIRED => $query
                ->where('status', self::STATUS_ACTIVE)
                ->whereNotNull('ends_at')
                ->whereDate('ends_at', '<', $today),
            self::STATE_EXHAUSTED => $query
                ->where('status', '!=', self::STATUS_DRAFT)
                ->whereNotNull('usage_limit')
                ->whereColumn('used_count', '>=', 'usage_limit'),
            default => $query,
        };
    }

    /** @param Builder<Promotion> $query */
    public function scopeSorted(Builder $query, ?string $sort): Builder
    {
        return match ($sort) {
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'usage' => $query->orderByDesc('used_count')->orderBy('name'),
            'name' => $query->orderBy('name'),
            'ending' => $query->orderByRaw('ends_at IS NULL, ends_at')->orderBy('ends_at'),
            default => $query->orderByDesc('priority')->orderByDesc('id'),
        };
    }

    /* --------------------------------------------------------- Accessors */

    /** @return array{label: string, icon: string, tone: string, hint: string} */
    public function getTypeMetaAttribute(): array
    {
        return self::TYPES[$this->type] ?? [
            'label' => $this->type,
            'icon' => 'bi-tag',
            'tone' => 'slate',
            'hint' => '',
        ];
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type_meta['label'];
    }

    /**
     * Trạng thái hiệu lực thực tế, tổng hợp từ status + thời gian + lượt dùng.
     */
    public function getStateAttribute(): string
    {
        if ($this->status === self::STATUS_DRAFT) {
            return self::STATE_DRAFT;
        }

        if ($this->status === self::STATUS_PAUSED) {
            return self::STATE_PAUSED;
        }

        $now = now();

        if ($this->starts_at && $this->starts_at->copy()->startOfDay()->gt($now)) {
            return self::STATE_UPCOMING;
        }

        if ($this->ends_at && $this->ends_at->copy()->endOfDay()->lt($now)) {
            return self::STATE_EXPIRED;
        }

        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return self::STATE_EXHAUSTED;
        }

        return self::STATE_RUNNING;
    }

    public function getStateLabelAttribute(): string
    {
        return self::STATES[$this->state]['label'] ?? $this->state;
    }

    public function getStateToneAttribute(): string
    {
        return self::STATES[$this->state]['tone'] ?? 'slate';
    }

    public function getStateIconAttribute(): string
    {
        return self::STATES[$this->state]['icon'] ?? 'bi-dot';
    }

    /** Dòng chú thích nhỏ dưới badge trạng thái. */
    public function getStateHintAttribute(): string
    {
        return match ($this->state) {
            self::STATE_RUNNING => $this->ends_at
                ? 'Còn '.max(0, (int) now()->startOfDay()->diffInDays($this->ends_at->copy()->startOfDay(), false)).' ngày'
                : 'Đang hiệu lực',
            self::STATE_UPCOMING => 'Bắt đầu '.$this->starts_at?->format('d/m/Y'),
            self::STATE_EXPIRED => 'Kết thúc '.$this->ends_at?->format('d/m/Y'),
            self::STATE_EXHAUSTED => 'Đã dùng hết '.number_format((int) $this->usage_limit, 0, ',', '.').' lượt',
            self::STATE_DRAFT => 'Chưa phát hành',
            self::STATE_PAUSED => 'Tạm ngưng phát hành',
            default => '',
        };
    }

    public function getUsagePercentAttribute(): int
    {
        if (! $this->usage_limit || $this->usage_limit <= 0) {
            return 0;
        }

        return (int) min(100, round($this->used_count / $this->usage_limit * 100));
    }

    public function getUsageLabelAttribute(): string
    {
        $used = number_format((int) $this->used_count, 0, ',', '.');

        return $this->usage_limit
            ? $used.' / '.number_format((int) $this->usage_limit, 0, ',', '.')
            : $used.' / không giới hạn';
    }

    /** "20/11/2026 – 25/12/2026" hoặc "Không giới hạn". */
    public function getScheduleLabelAttribute(): string
    {
        if (! $this->starts_at && ! $this->ends_at) {
            return 'Không giới hạn';
        }

        $from = $this->starts_at?->format('d/m/Y') ?? 'Không giới hạn';
        $to = $this->ends_at?->format('d/m/Y') ?? 'Không giới hạn';

        return $from.' – '.$to;
    }

    public function getTimeWindowLabelAttribute(): ?string
    {
        if ($this->type !== self::TYPE_HAPPY || ! $this->happy_start_time || ! $this->happy_end_time) {
            return null;
        }

        return $this->happy_start_time.' – '.$this->happy_end_time;
    }

    /** @return array<int, string> */
    public function getWeekdayLabelsAttribute(): array
    {
        $values = array_filter(array_map('intval', explode(',', (string) $this->weekdays)));

        return array_values(array_filter(
            self::WEEKDAYS,
            fn (int $day) => in_array($day, $values, true),
            ARRAY_FILTER_USE_KEY
        ));
    }

    public function getWeekdaysLabelAttribute(): ?string
    {
        $labels = $this->weekday_labels;

        return $labels === [] ? null : implode(', ', $labels);
    }

    /** @return array<int, int> */
    public function getWeekdayValuesAttribute(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->weekdays))));
    }

    /** Tiêu đề ưu đãi: "10%", "20%", "Combo 45.000đ". */
    public function getDiscountHeadlineAttribute(): string
    {
        if ($this->type === self::TYPE_COMBO) {
            return 'Combo '.vnd($this->combo_price);
        }

        return self::formatPercent($this->discount_percent);
    }

    /** @return array<int, string> */
    public function getConditionLabelsAttribute(): array
    {
        $lines = [];

        $minOrder = (float) $this->min_order_amount > 0
            ? vnd($this->min_order_amount)
            : 'Không yêu cầu';

        if ($this->type === self::TYPE_COMBO) {
            $lines[] = 'Đơn tối thiểu: '.$minOrder;
        } else {
            if ((float) $this->max_discount_amount > 0) {
                $lines[] = 'Giảm tối đa '.vnd($this->max_discount_amount);
            }

            $lines[] = 'Đơn tối thiểu: '.$minOrder;
        }

        if ($this->per_customer_limit) {
            $lines[] = 'Mỗi khách '.$this->per_customer_limit.' lượt';
        }

        return $lines;
    }

    public function getAppliesToLabelAttribute(): string
    {
        return $this->applies_to === 'product' ? 'Theo món chỉ định' : 'Toàn menu';
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'Đang phát hành',
            self::STATUS_PAUSED => 'Tạm dừng',
            default => 'Nháp',
        };
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public static function formatPercent(float|int|string|null $value): string
    {
        $number = (float) $value;
        $decimals = fmod($number, 1.0) === 0.0 ? 0 : 1;

        return number_format($number, $decimals, ',', '.').'%';
    }
}
