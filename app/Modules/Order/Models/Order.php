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

    /** Đơn do nhân viên tạo trên POS. */
    public const SOURCE_POS = 'pos';

    /** Đơn khách tự gọi từ menu QR tại bàn. */
    public const SOURCE_QR = 'qr';

    /** Nhóm kênh: bán trực tiếp tại quán (tại bàn + ghé mua take away). */
    public const CHANNEL_TYPE_OFFLINE = 'offline';

    /** Nhóm kênh: đơn đến từ ứng dụng giao đồ ăn. */
    public const CHANNEL_TYPE_ONLINE = 'online';

    public const CHANNEL_DINE_IN = 'dine_in';

    public const CHANNEL_TAKEAWAY = 'takeaway';

    public const CHANNEL_GRABFOOD = 'grabfood';

    public const CHANNEL_SHOPEEFOOD = 'shopeefood';

    public const CHANNEL_BEFOOD = 'befood';

    public const CHANNEL_GOFOOD = 'gofood';

    public const CHANNEL_BAEMIN = 'baemin';

    public const CHANNEL_TIKTOKSHOP = 'tiktokshop';

    public const CHANNEL_OTHER = 'other';

    /**
     * Danh mục kênh bán: label + nhóm + icon + gợi ý hiển thị.
     *
     * @var array<string, array{label: string, group: string, icon: string, hint: string}>
     */
    public const CHANNELS = [
        self::CHANNEL_DINE_IN => [
            'label' => 'Tại bàn',
            'group' => self::CHANNEL_TYPE_OFFLINE,
            'icon' => 'bi-grid-3x3-gap',
            'hint' => 'Khách ngồi tại quán',
        ],
        self::CHANNEL_TAKEAWAY => [
            'label' => 'Khách ghé mua',
            'group' => self::CHANNEL_TYPE_OFFLINE,
            'icon' => 'bi-bag',
            'hint' => 'Take away tại quầy',
        ],
        self::CHANNEL_GRABFOOD => [
            'label' => 'GrabFood',
            'group' => self::CHANNEL_TYPE_ONLINE,
            'icon' => 'bi-scooter',
            'hint' => 'Đơn GrabFood',
        ],
        self::CHANNEL_SHOPEEFOOD => [
            'label' => 'ShopeeFood',
            'group' => self::CHANNEL_TYPE_ONLINE,
            'icon' => 'bi-scooter',
            'hint' => 'Đơn ShopeeFood',
        ],
        self::CHANNEL_BEFOOD => [
            'label' => 'beFood',
            'group' => self::CHANNEL_TYPE_ONLINE,
            'icon' => 'bi-scooter',
            'hint' => 'Đơn beFood (Be Group)',
        ],
        self::CHANNEL_GOFOOD => [
            'label' => 'GoFood',
            'group' => self::CHANNEL_TYPE_ONLINE,
            'icon' => 'bi-scooter',
            'hint' => 'Đơn GoFood (Gojek)',
        ],
        self::CHANNEL_BAEMIN => [
            'label' => 'Baemin',
            'group' => self::CHANNEL_TYPE_ONLINE,
            'icon' => 'bi-scooter',
            'hint' => 'Đơn Baemin còn lưu trên hệ thống',
        ],
        self::CHANNEL_TIKTOKSHOP => [
            'label' => 'TikTok Shop',
            'group' => self::CHANNEL_TYPE_ONLINE,
            'icon' => 'bi-bag-check',
            'hint' => 'Đơn TikTok Shop / TikTok Food',
        ],
        self::CHANNEL_OTHER => [
            'label' => 'App khác',
            'group' => self::CHANNEL_TYPE_ONLINE,
            'icon' => 'bi-three-dots',
            'hint' => 'Ứng dụng giao đồ ăn khác',
        ],
    ];

    /** Kênh được phép chọn khi tạo đơn mang về trên POS. */
    public const TAKEAWAY_CHANNELS = [
        self::CHANNEL_TAKEAWAY,
        self::CHANNEL_GRABFOOD,
        self::CHANNEL_SHOPEEFOOD,
        self::CHANNEL_BEFOOD,
        self::CHANNEL_GOFOOD,
        self::CHANNEL_BAEMIN,
        self::CHANNEL_TIKTOKSHOP,
        self::CHANNEL_OTHER,
    ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** Đơn đã thanh toán nhưng được hoàn tiền toàn bộ (đơn gốc vẫn giữ nguyên). */
    public const STATUS_REFUNDED = 'refunded';

    /** Đơn đã được gộp vào đơn khác (món đã chuyển hết, không còn doanh thu). */
    public const STATUS_MERGED = 'merged';

    /** Orders that still occupy a table / are being edited. */
    public const OPEN_STATUSES = [self::STATUS_DRAFT, self::STATUS_PENDING];

    protected $fillable = [
        'code', 'type', 'source', 'channel', 'channel_type', 'dining_table_id', 'status',
        'subtotal', 'discount_amount', 'promotion_discount', 'points_discount', 'total',
        'vat_rate', 'vat_amount', 'vat_included',
        'promotion_id', 'promotion_code', 'promotion_name',
        'split_from_order_id', 'merged_into_order_id',
        'customer_id', 'customer_name', 'customer_phone', 'note',
        'points_redeemed', 'points_earned', 'loyalty_settled_at',
        'payment_method', 'paid_amount', 'change_amount',
        'refund_status', 'refunded_amount', 'refunded_at', 'refunded_by',
        'created_by', 'shift_id', 'checked_out_at',
    ];

    protected static function booted(): void
    {
        // channel_type luôn khớp channel, tránh lệch khi đổi kênh về sau.
        static::saving(function (self $order) {
            if ($order->channel) {
                $order->channel_type = self::channelGroup($order->channel);
            }
        });

        // Bảo đảm mọi đơn đều có kênh: đơn không truyền channel (QR, luồng cũ...)
        // được suy ra từ type để thống kê online/offline không bị khoảng trống.
        static::creating(function (self $order) {
            if (! $order->channel) {
                $order->channel = $order->type === self::TYPE_TAKEAWAY
                    ? self::CHANNEL_TAKEAWAY
                    : self::CHANNEL_DINE_IN;
                $order->channel_type = self::channelGroup($order->channel);
            }
        });
    }

    public static function channelGroup(string $channel): string
    {
        return self::CHANNELS[$channel]['group'] ?? self::CHANNEL_TYPE_OFFLINE;
    }

    public static function channelLabel(?string $channel): string
    {
        if (! $channel) {
            return '—';
        }

        return self::CHANNELS[$channel]['label'] ?? ucfirst($channel);
    }

    /**
     * Danh mục kênh cho giao diện: offline trước, online sau.
     *
     * @param  array<int, string>|null  $only
     * @return array<string, array{label: string, group: string, icon: string, hint: string}>
     */
    public static function channels(?array $only = null): array
    {
        $channels = self::CHANNELS;

        if ($only !== null) {
            $channels = array_intersect_key($channels, array_flip($only));
        }

        return $channels;
    }

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'promotion_discount' => 'decimal:2',
            'points_discount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'vat_included' => 'boolean',
            'total' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'checked_out_at' => 'datetime',
            'refunded_at' => 'datetime',
            'points_redeemed' => 'integer',
            'points_earned' => 'integer',
            'loyalty_settled_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(OrderRefund::class)->latest('id');
    }

    /** Khách hàng thân thiết gắn với đơn (nếu có). */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Customer\Models\Customer::class);
    }

    public function refunder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    /** Yêu cầu hoàn tiền đang chờ duyệt (nếu có). */
    public function pendingRefund(): ?OrderRefund
    {
        if ($this->relationLoaded('refunds')) {
            return $this->refunds->firstWhere('status', OrderRefund::STATUS_PENDING);
        }

        return $this->refunds()->where('status', OrderRefund::STATUS_PENDING)->first();
    }

    public function refundableAmount(): float
    {
        return max(0, round((float) $this->total - (float) $this->refunded_amount, 2));
    }

    /** Chỉ đơn đã thu tiền, chưa hoàn hết và không có yêu cầu nào đang chờ. */
    public function isRefundable(): bool
    {
        return $this->status === self::STATUS_COMPLETED
            && $this->refundableAmount() > 0
            && $this->pendingRefund() === null;
    }

    public function getRefundStatusLabelAttribute(): ?string
    {
        return match ($this->refund_status) {
            OrderRefund::STATUS_PENDING => 'Chờ duyệt hoàn tiền',
            OrderRefund::STATUS_APPROVED => 'Đã hoàn tiền',
            OrderRefund::STATUS_REJECTED => 'Yêu cầu hoàn bị từ chối',
            default => null,
        };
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

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Promotion\Models\Promotion::class);
    }

    /** Đơn gốc nếu đơn này được tạo bằng thao tác tách. */
    public function splitParent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'split_from_order_id');
    }

    /** Đơn đích nếu đơn này đã bị gộp vào đơn khác. */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_order_id');
    }

    /** Khách đã được giảm bao nhiêu (thủ công + khuyến mãi + điểm). */
    public function getDiscountTotalAttribute(): float
    {
        return (float) $this->discount_amount + (float) $this->promotion_discount + (float) $this->points_discount;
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

    public function getSourceLabelAttribute(): string
    {
        return match ($this->source) {
            self::SOURCE_QR => 'Khách tự gọi (QR)',
            default => 'Nhân viên tạo',
        };
    }

    public function isQrOrder(): bool
    {
        return $this->source === self::SOURCE_QR;
    }

    /** Tên kênh bán, ví dụ "GrabFood" hay "Khách ghé mua". */
    public function getChannelLabelAttribute(): string
    {
        return self::channelLabel($this->channel);
    }

    /** Nhóm kênh online/offline (luôn có giá trị kể cả đơn cũ). */
    public function getChannelTypeLabelAttribute(): string
    {
        return $this->isOnlineOrder() ? 'Online' : 'Offline';
    }

    public function isOnlineOrder(): bool
    {
        return $this->channel_type === self::CHANNEL_TYPE_ONLINE;
    }

    public function scopeOnline($query)
    {
        return $query->where('channel_type', self::CHANNEL_TYPE_ONLINE);
    }

    public function scopeOffline($query)
    {
        return $query->where('channel_type', self::CHANNEL_TYPE_OFFLINE);
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->status === self::STATUS_REFUNDED) {
            return 'Đã hoàn tiền';
        }

        return match ($this->status) {
            self::STATUS_DRAFT => 'Chưa gửi bếp',
            self::STATUS_PENDING => 'Đang phục vụ',
            self::STATUS_COMPLETED => 'Đã thanh toán',
            self::STATUS_CANCELLED => 'Đã hủy',
            self::STATUS_MERGED => 'Đã gộp đơn',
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
        $subtotal = max(0, (float) $this->items()->sum('line_total'));

        // Xoá bớt món sau khi đã áp giảm giá có thể làm subtotal tụt xuống dưới mức
        // giảm đã lưu. Clamp lại tại đây để discount_amount/promotion_discount không
        // bao giờ vượt quá tiền hàng, tránh cột giảm giá hiển thị và báo cáo sai
        // trong khi total vẫn chỉ max(0, ...).
        // Khuyến mãi do engine tính lại nên giữ nguyên (chỉ chặn trần subtotal),
        // phần giảm giá tay và giảm bằng điểm bị cắt theo phần còn lại.
        $promotion = min(max(0, (float) $this->promotion_discount), $subtotal);
        $discount = min(max(0, (float) $this->discount_amount), $subtotal - $promotion);
        $points = min(max(0, (float) $this->points_discount), $subtotal - $promotion - $discount);

        $this->subtotal = $subtotal;
        $this->discount_amount = $discount;
        $this->promotion_discount = $promotion;
        $this->points_discount = $points;
        // Điểm đã dùng phải khớp giá trị giảm thực tế sau khi chặn trần.
        if ((float) $points < (float) $this->getOriginal('points_discount')) {
            $this->points_redeemed = (int) floor($points / max(1, (float) config('loyalty.redeem.point_value', 1000)));
        }
        $this->total = $subtotal - $discount - $promotion - $points;

        $this->applyVat();

        return $this;
    }

    /**
     * Áp VAT theo cấu hình Cài đặt → Thuế & phí cho tổng tiền hiện tại.
     *
     * - Giá đã bao gồm VAT: total giữ nguyên, chỉ tách vat_amount ra để hiển thị/in bill.
     * - Giá chưa bao gồm VAT: cộng thêm vat_amount vào total.
     */
    protected function applyVat(): void
    {
        $enabled = (bool) config('pos.vat.enabled', false);
        $rate = max(0.0, (float) config('pos.vat.rate', 0));
        $included = (bool) config('pos.vat.included', true);
        $net = max(0.0, (float) $this->total);

        if (! $enabled || $rate <= 0 || $net <= 0) {
            $this->vat_rate = 0;
            $this->vat_amount = 0;
            $this->vat_included = false;

            return;
        }

        if ($included) {
            // Tách thuế khỏi giá đã bao gồm: net = gốc + VAT.
            $this->vat_amount = round($net - $net / (1 + $rate / 100));
            $this->total = $net;
        } else {
            $this->vat_amount = round($net * $rate / 100);
            $this->total = $net + (float) $this->vat_amount;
        }

        $this->vat_rate = $rate;
        $this->vat_included = $included;
    }

    /** Nhãn thuế suất gọn: 8% hoặc 8,5%. */
    public function getVatLabelAttribute(): ?string
    {
        if ((float) $this->vat_rate <= 0) {
            return null;
        }

        $rate = rtrim(rtrim(number_format((float) $this->vat_rate, 2, ',', '.'), '0'), ',');

        return 'VAT '.$rate.'%';
    }

    /**
     * Generate a readable daily order code, e.g. POS-241124-0007.
     */
    public static function generateCode(): string
    {
        $prefix = 'POS-'.now()->format('ymd').'-';

        // Ngoài MySQL (test sqlite...) không có khóa record; dùng cách đọc max.
        if (DB::connection()->getDriverName() !== 'mysql') {
            $lastToday = static::query()
                ->where('code', 'like', $prefix.'%')
                ->orderByDesc('code')
                ->value('code');

            return static::formatCode($prefix, $lastToday);
        }

        // Cấp số qua bảng order_code_sequences: mỗi ngày một dòng. Một câu upsert
        // nguyên tử vừa tạo vừa tăng số, nên không có khe đọc-rồi-ghi và không cần
        // lo snapshot REPEATABLE READ cũ (nguyên nhân bản cũ sinh trùng mã).
        // LAST_INSERT_ID(expr) là biến theo phiên nên phiên khác chen vào không
        // làm sai số vừa cấp.
        $day = now()->toDateString();

        $lastToday = static::query()
            ->where('code', 'like', $prefix.'%')
            ->orderByDesc('code')
            ->value('code');
        $seed = $lastToday ? (int) substr($lastToday, -4) : 0;

        $affected = DB::affectingStatement(
            'INSERT INTO order_code_sequences (day, last_number, created_at, updated_at) '
            .'VALUES (?, LAST_INSERT_ID(?), NOW(), NOW()) '
            .'ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1), updated_at = NOW()',
            [$day, $seed + 1],
        );

        // Cả hai nhánh đều set LAST_INSERT_ID nên chỉ cần đọc lại biến phiên.
        $next = (int) DB::selectOne('SELECT LAST_INSERT_ID() AS next')->next;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    protected static function formatCode(string $prefix, ?string $lastCode): string
    {
        $next = $lastCode ? ((int) substr($lastCode, -4)) + 1 : 1;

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
                if (! static::isDuplicateCode($e) || $attempts >= 5) {
                    throw $e;
                }

                usleep(50_000);
            }
        }
    }

    /**
     * Lỗi vi phạm unique index "mỗi bàn một đơn mở" (orders_open_table_unique).
     */
    public static function isDuplicateOpenTable(QueryException $e): bool
    {
        $sqlState = (string) (($e->errorInfo[0] ?? null) ?: $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000'
            && $driverCode === 1062
            && str_contains($e->getMessage(), 'orders_open_table_unique');
    }

    protected static function isDuplicateCode(QueryException $e): bool
    {
        $sqlState = (string) (($e->errorInfo[0] ?? null) ?: $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000'
            && ($driverCode === 1062 || str_contains($e->getMessage(), 'orders_code_unique'));
    }
}
