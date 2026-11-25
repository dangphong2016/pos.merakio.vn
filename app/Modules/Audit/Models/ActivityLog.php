<?php

namespace App\Modules\Audit\Models;

use App\Models\User;
use App\Modules\Order\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Append-only journal of staff actions.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $user_name
 * @property string|null $user_role
 * @property string $action
 * @property string $category
 * @property string $description
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property int|null $order_id
 * @property string|null $order_code
 * @property int|null $table_id
 * @property string|null $table_name
 * @property string|null $amount
 * @property array<string, mixed>|null $meta
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
class ActivityLog extends Model
{
    public const CATEGORY_ORDER = 'order';

    public const CATEGORY_KITCHEN = 'kitchen';

    public const CATEGORY_PRINT = 'print';

    public const CATEGORY_AUTH = 'auth';

    public const CATEGORY_SHIFT = 'shift';

    public const CATEGORY_SYSTEM = 'system';

    /** @var array<string, array{label: string, icon: string}> */
    public const CATEGORIES = [
        self::CATEGORY_ORDER => ['label' => 'Đơn hàng', 'icon' => 'bi-bag-check'],
        self::CATEGORY_KITCHEN => ['label' => 'Bếp', 'icon' => 'bi-fire'],
        self::CATEGORY_PRINT => ['label' => 'In ấn', 'icon' => 'bi-printer'],
        self::CATEGORY_AUTH => ['label' => 'Đăng nhập', 'icon' => 'bi-shield-lock'],
        self::CATEGORY_SHIFT => ['label' => 'Ca làm việc', 'icon' => 'bi-clock-history'],
        self::CATEGORY_SYSTEM => ['label' => 'Hệ thống', 'icon' => 'bi-activity'],
    ];

    /**
     * action => [label, category, icon, tone].
     * Tone drives the badge colour in the admin journal.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public const ACTIONS = [
        'auth.login' => ['Đăng nhập', self::CATEGORY_AUTH, 'bi-box-arrow-in-right', 'info'],
        'auth.login_failed' => ['Đăng nhập thất bại', self::CATEGORY_AUTH, 'bi-shield-exclamation', 'danger'],
        'auth.logout' => ['Đăng xuất', self::CATEGORY_AUTH, 'bi-box-arrow-right', 'muted'],

        'order.create' => ['Tạo đơn', self::CATEGORY_ORDER, 'bi-plus-circle', 'success'],
        'order.item.add' => ['Thêm món', self::CATEGORY_ORDER, 'bi-bag-plus', 'success'],
        'order.item.update' => ['Sửa món', self::CATEGORY_ORDER, 'bi-pencil-square', 'info'],
        'order.item.remove' => ['Xóa món', self::CATEGORY_ORDER, 'bi-trash3', 'danger'],
        'order.discount' => ['Giảm giá', self::CATEGORY_ORDER, 'bi-percent', 'warning'],
        'order.note' => ['Thông tin khách', self::CATEGORY_ORDER, 'bi-person-lines-fill', 'info'],
        'order.transfer' => ['Chuyển bàn', self::CATEGORY_ORDER, 'bi-arrow-left-right', 'info'],
        'order.confirm' => ['Gửi bếp', self::CATEGORY_ORDER, 'bi-send-check', 'success'],
        'order.checkout' => ['Thanh toán', self::CATEGORY_ORDER, 'bi-cash-coin', 'success'],
        'order.cancel' => ['Hủy đơn', self::CATEGORY_ORDER, 'bi-x-octagon', 'danger'],

        'shift.open' => ['Mở ca', self::CATEGORY_SHIFT, 'bi-unlock', 'success'],
        'shift.spot' => ['Kiểm đếm ca', self::CATEGORY_SHIFT, 'bi-calculator', 'warning'],
        'shift.handover' => ['Bàn giao ca', self::CATEGORY_SHIFT, 'bi-arrow-left-right', 'info'],
        'shift.close' => ['Đóng ca', self::CATEGORY_SHIFT, 'bi-lock', 'dark'],
        'shift.reconcile' => ['Đối soát ca', self::CATEGORY_SHIFT, 'bi-shield-check', 'success'],

        'kitchen.item' => ['Bếp cập nhật', self::CATEGORY_KITCHEN, 'bi-fire', 'warning'],

        'print.kitchen_ticket' => ['In phiếu bếp', self::CATEGORY_PRINT, 'bi-printer', 'print'],
        'print.labels' => ['In tem ly', self::CATEGORY_PRINT, 'bi-tags', 'print'],
        'print.receipt' => ['In bill', self::CATEGORY_PRINT, 'bi-receipt', 'print'],
        'print.prebill' => ['In tạm tính', self::CATEGORY_PRINT, 'bi-file-earmark-text', 'print'],

        'system.request' => ['Thao tác khác', self::CATEGORY_SYSTEM, 'bi-activity', 'muted'],
    ];

    /** Vietnamese labels for meta keys shown as chips in the journal. */
    private const META_LABELS = [
        'quantity' => 'SL',
        'quantity_before' => 'SL trước',
        'quantity_after' => 'SL sau',
        'unit_price' => 'Đơn giá',
        'note' => 'Ghi chú',
        'modifiers' => 'Topping',
        'status' => 'Trạng thái',
        'from' => 'Từ',
        'to' => 'Đến',
        'payment_method' => 'Thanh toán',
        'paid' => 'Khách đưa',
        'change' => 'Tiền thừa',
        'items' => 'Số món',
        'sent_count' => 'Món gửi bếp',
        'customer' => 'Khách',
        'phone' => 'SĐT',
        'discount' => 'Giảm',
        'total' => 'Tổng',
        'route' => 'Route',
        'method' => 'Method',
        'path' => 'Đường dẫn',
        'username' => 'Tài khoản',
        'shift' => 'Ca',
        'opening_cash' => 'Tiền đầu ca',
        'counted' => 'Kiểm đếm',
        'expected' => 'Dự kiến',
        'difference' => 'Chênh lệch',
    ];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'amount' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @param Builder<ActivityLog> $query */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->where('created_at', '>=', $from->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->where('created_at', '<=', $to->endOfDay()))
            ->when($filters['user_id'] ?? null, fn (Builder $q, $userId) => $q->where('user_id', (int) $userId))
            ->when($filters['category'] ?? null, fn (Builder $q, $category) => $q->where('category', $category))
            ->when($filters['action'] ?? null, fn (Builder $q, $action) => $q->where('action', $action))
            ->when($filters['q'] ?? null, function (Builder $q, string $keyword) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($keyword)).'%';

                $q->where(function (Builder $inner) use ($like) {
                    $inner->where('description', 'like', $like)
                        ->orWhere('order_code', 'like', $like)
                        ->orWhere('user_name', 'like', $like)
                        ->orWhere('table_name', 'like', $like);
                });
            });
    }

    public function getActionLabelAttribute(): string
    {
        return self::ACTIONS[$this->action][0] ?? $this->action;
    }

    public function getActionIconAttribute(): string
    {
        return self::ACTIONS[$this->action][2] ?? 'bi-dot';
    }

    public function getActionToneAttribute(): string
    {
        return self::ACTIONS[$this->action][3] ?? 'muted';
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category]['label'] ?? $this->category;
    }

    public function getInitialsAttribute(): string
    {
        $words = preg_split('/\s+/u', trim((string) ($this->user_name ?? ''))) ?: [];
        $initials = '';

        foreach (array_slice($words, 0, 2) as $word) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $initials !== '' ? $initials : '?';
    }

    /**
     * Human readable meta pairs for the UI.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function getMetaChipsAttribute(): array
    {
        $meta = $this->meta ?? [];
        $chips = [];

        foreach ($meta as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $label = self::META_LABELS[$key] ?? Str::headline((string) $key);

            if (is_array($value)) {
                $value = collect($value)
                    ->map(fn ($entry) => is_array($entry) ? implode(' ', array_filter($entry, 'is_scalar')) : $entry)
                    ->filter(fn ($entry) => is_scalar($entry) && (string) $entry !== '')
                    ->implode(', ');
            } elseif (is_bool($value)) {
                $value = $value ? 'Có' : 'Không';
            }

            if (! is_scalar($value) || (string) $value === '') {
                continue;
            }

            $chips[] = ['label' => $label, 'value' => (string) $value];

            if (count($chips) >= 6) {
                break;
            }
        }

        return $chips;
    }
}
