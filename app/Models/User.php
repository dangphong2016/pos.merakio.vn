<?php

namespace App\Models;

use App\Modules\Order\Models\Order;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'username', 'email', 'password', 'role', 'is_active', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_MANAGER = 'manager';

    public const ROLE_STAFF = 'staff';

    /** Tablet at the bar: KDS only, no POS, no revenue. */
    public const ROLE_KITCHEN = 'kitchen';

    /**
     * Role catalogue for the account management screens.
     *
     * @var array<string, array{label: string, icon: string, tone: string, hint: string}>
     */
    public const ROLES = [
        self::ROLE_ADMIN => [
            'label' => 'Quản trị viên',
            'icon' => 'bi-shield-lock',
            'tone' => 'brand',
            'hint' => 'Toàn quyền: doanh thu, khuyến mãi, nhật ký và tài khoản.',
        ],
        self::ROLE_MANAGER => [
            'label' => 'Quản lý',
            'icon' => 'bi-clipboard-check',
            'tone' => 'violet',
            'hint' => 'Vận hành cửa hàng, ca làm, hoàn tiền; không xem doanh thu.',
        ],
        self::ROLE_STAFF => [
            'label' => 'Nhân viên',
            'icon' => 'bi-person-badge',
            'tone' => 'green',
            'hint' => 'Bán hàng tại quầy POS, mở/đóng ca của mình.',
        ],
        self::ROLE_KITCHEN => [
            'label' => 'Bếp pha chế',
            'icon' => 'bi-cup-hot',
            'tone' => 'amber',
            'hint' => 'Chỉ màn hình bếp (KDS); không vào POS, không thấy doanh thu.',
        ],
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deleted_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isManager(): bool
    {
        return $this->role === self::ROLE_MANAGER;
    }

    public function canManageStore(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_MANAGER], true);
    }

    public function isKitchen(): bool
    {
        return $this->role === self::ROLE_KITCHEN;
    }

    public function isArchived(): bool
    {
        return $this->trashed();
    }

    /** Đơn hàng do tài khoản này tạo (kể cả đơn đã hủy). */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'created_by');
    }

    /**
     * Tài khoản đang hoạt động bình thường.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Tổng số bản ghi nghiệp vụ đang tham chiếu tới tài khoản này.
     *
     * Một tài khoản đã tạo đơn, ghi nhật ký, mở ca hay duyệt hoàn tiền sẽ luôn
     * được giữ lại dưới dạng lưu trữ (soft delete) để bảo toàn lịch sử.
     */
    public function footprintTotal(): int
    {
        return (int) (static::footprints([(int) $this->getKey()])[(int) $this->getKey()] ?? 0);
    }

    public function hasFootprint(): bool
    {
        return $this->footprintTotal() > 0;
    }

    /**
     * Đếm gộp "dấu vết" của nhiều tài khoản trong vài truy vấn, phục vụ danh sách.
     *
     * @param  array<int, int|string>  $ids
     * @return array<int, int> user_id => tổng số bản ghi tham chiếu
     */
    public static function footprints(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $map = array_fill_keys($ids, 0);

        if ($ids === []) {
            return $map;
        }

        $bump = static function (array $pairs) use (&$map): void {
            foreach ($pairs as $userId => $total) {
                $userId = (int) $userId;
                if (array_key_exists($userId, $map)) {
                    $map[$userId] += (int) $total;
                }
            }
        };

        $grouped = static fn (string $table, string $column): array => DB::table($table)
            ->selectRaw($column.' as uid, count(*) as total')
            ->whereIn($column, $ids)
            ->groupBy($column)
            ->pluck('total', 'uid')
            ->all();

        $bump($grouped('orders', 'created_by'));
        $bump($grouped('orders', 'refunded_by'));
        $bump($grouped('order_refunds', 'requested_by'));
        $bump($grouped('order_refunds', 'approved_by'));
        $bump($grouped('activity_logs', 'user_id'));
        $bump($grouped('shifts', 'user_id'));
        $bump($grouped('shifts', 'opened_by'));
        $bump($grouped('shifts', 'closed_by'));
        $bump($grouped('shifts', 'reconciled_by'));
        $bump($grouped('shift_events', 'user_id'));
        $bump($grouped('shift_cash_counts', 'counted_by'));
        $bump($grouped('shift_handovers', 'from_user_id'));
        $bump($grouped('shift_handovers', 'to_user_id'));

        return $map;
    }

    public function getRoleLabelAttribute(): string
    {
        return self::ROLES[$this->role]['label'] ?? 'Nhân viên';
    }

    public function getRoleIconAttribute(): string
    {
        return self::ROLES[$this->role]['icon'] ?? 'bi-person';
    }

    public function getRoleToneAttribute(): string
    {
        return self::ROLES[$this->role]['tone'] ?? 'green';
    }

    public function getInitialsAttribute(): string
    {
        $words = preg_split('/\s+/u', trim((string) $this->name)) ?: [];
        $initials = '';

        foreach ($words as $word) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return mb_substr($initials !== '' ? $initials : '?', 0, 2);
    }
}
