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

    public const CATEGORY_PROMOTION = 'promotion';

    /** Quản trị tài khoản nội bộ (thêm/sửa/khóa/lưu trữ). */
    public const CATEGORY_USER = 'user';

    /** Cấu hình tùy chọn món: nhóm tùy chọn và từng lựa chọn. */
    public const CATEGORY_MODIFIER = 'modifier';

    /** Sơ đồ bàn: khu vực, bàn và mã QR gọi món. */
    public const CATEGORY_TABLE = 'table';

    /** Kho nguyên liệu: nguyên liệu, nhóm nguyên liệu và đơn vị tính. */
    public const CATEGORY_INGREDIENT = 'ingredient';

    /** Thực đơn: sản phẩm, biến thể, công thức và danh mục món. */
    public const CATEGORY_PRODUCT = 'product';

    /** Kho hàng: phiếu nhập, phiếu xuất, điều chỉnh tồn và biến động kho. */
    public const CATEGORY_STOCK = 'stock';

    public const CATEGORY_SYSTEM = 'system';

    /** @var array<string, array{label: string, icon: string}> */
    public const CATEGORIES = [
        self::CATEGORY_USER => ['label' => 'Tài khoản', 'icon' => 'bi-people'],
        self::CATEGORY_ORDER => ['label' => 'Đơn hàng', 'icon' => 'bi-bag-check'],
        self::CATEGORY_KITCHEN => ['label' => 'Bếp', 'icon' => 'bi-fire'],
        self::CATEGORY_PRINT => ['label' => 'In ấn', 'icon' => 'bi-printer'],
        self::CATEGORY_AUTH => ['label' => 'Đăng nhập', 'icon' => 'bi-shield-lock'],
        self::CATEGORY_SHIFT => ['label' => 'Ca làm việc', 'icon' => 'bi-clock-history'],
        self::CATEGORY_PROMOTION => ['label' => 'Khuyến mãi', 'icon' => 'bi-ticket-perforated'],
        self::CATEGORY_MODIFIER => ['label' => 'Tùy chọn món', 'icon' => 'bi-sliders'],
        self::CATEGORY_TABLE => ['label' => 'Bàn & khu vực', 'icon' => 'bi-grid-3x3-gap'],
        self::CATEGORY_INGREDIENT => ['label' => 'Kho nguyên liệu', 'icon' => 'bi-box-seam'],
        self::CATEGORY_PRODUCT => ['label' => 'Thực đơn', 'icon' => 'bi-cup-straw'],
        self::CATEGORY_STOCK => ['label' => 'Kho hàng', 'icon' => 'bi-boxes'],
        self::CATEGORY_SYSTEM => ['label' => 'Hệ thống', 'icon' => 'bi-activity'],
    ];

    /**
     * action => [label, category, icon, tone].
     * Tone drives the badge colour in the admin journal.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public const ACTIONS = [
        'user.create' => ['Tạo tài khoản', self::CATEGORY_USER, 'bi-person-plus', 'success'],
        'user.update' => ['Sửa tài khoản', self::CATEGORY_USER, 'bi-person-gear', 'info'],
        'user.activate' => ['Kích hoạt tài khoản', self::CATEGORY_USER, 'bi-person-check', 'success'],
        'user.deactivate' => ['Khóa tài khoản', self::CATEGORY_USER, 'bi-person-lock', 'warning'],
        'user.archive' => ['Lưu trữ tài khoản', self::CATEGORY_USER, 'bi-person-dash', 'danger'],
        'user.restore' => ['Khôi phục tài khoản', self::CATEGORY_USER, 'bi-arrow-counterclockwise', 'info'],
        'user.purge' => ['Xóa vĩnh viễn tài khoản', self::CATEGORY_USER, 'bi-trash3', 'danger'],

        'auth.login' => ['Đăng nhập', self::CATEGORY_AUTH, 'bi-box-arrow-in-right', 'info'],
        'auth.login_failed' => ['Đăng nhập thất bại', self::CATEGORY_AUTH, 'bi-shield-exclamation', 'danger'],
        'auth.logout' => ['Đăng xuất', self::CATEGORY_AUTH, 'bi-box-arrow-right', 'muted'],

        'order.create' => ['Tạo đơn', self::CATEGORY_ORDER, 'bi-plus-circle', 'success'],
        'order.qr' => ['Khách gọi món qua QR', self::CATEGORY_ORDER, 'bi-qr-code', 'success'],
        'order.item.add' => ['Thêm món', self::CATEGORY_ORDER, 'bi-bag-plus', 'success'],
        'order.item.update' => ['Sửa món', self::CATEGORY_ORDER, 'bi-pencil-square', 'info'],
        'order.item.remove' => ['Xóa món', self::CATEGORY_ORDER, 'bi-trash3', 'danger'],
        'order.discount' => ['Giảm giá', self::CATEGORY_ORDER, 'bi-percent', 'warning'],
        'order.note' => ['Thông tin khách', self::CATEGORY_ORDER, 'bi-person-lines-fill', 'info'],
        'order.transfer' => ['Chuyển bàn', self::CATEGORY_ORDER, 'bi-arrow-left-right', 'info'],
        'order.confirm' => ['Gửi bếp', self::CATEGORY_ORDER, 'bi-send-check', 'success'],
        'order.checkout' => ['Thanh toán', self::CATEGORY_ORDER, 'bi-cash-coin', 'success'],
        'order.cancel' => ['Hủy đơn', self::CATEGORY_ORDER, 'bi-x-octagon', 'danger'],
        'order.refund_request' => ['Yêu cầu hoàn tiền', self::CATEGORY_ORDER, 'bi-arrow-counterclockwise', 'warning'],
        'order.refund_approve' => ['Duyệt hoàn tiền', self::CATEGORY_ORDER, 'bi-cash-stack', 'danger'],
        'order.refund_reject' => ['Từ chối hoàn tiền', self::CATEGORY_ORDER, 'bi-slash-circle', 'muted'],

        'shift.open' => ['Mở ca', self::CATEGORY_SHIFT, 'bi-unlock', 'success'],
        'shift.spot' => ['Kiểm đếm ca', self::CATEGORY_SHIFT, 'bi-calculator', 'warning'],
        'shift.handover' => ['Bàn giao ca', self::CATEGORY_SHIFT, 'bi-arrow-left-right', 'info'],
        'shift.close' => ['Đóng ca', self::CATEGORY_SHIFT, 'bi-lock', 'dark'],
        'shift.reconcile' => ['Đối soát ca', self::CATEGORY_SHIFT, 'bi-shield-check', 'success'],

        'kitchen.item' => ['Bếp cập nhật', self::CATEGORY_KITCHEN, 'bi-fire', 'warning'],

        'print.kitchen_ticket' => ['In phiếu bếp', self::CATEGORY_PRINT, 'bi-printer', 'print'],
        'print.labels' => ['In tem ly', self::CATEGORY_PRINT, 'bi-tags', 'print'],
        'print.receipt' => ['In bill', self::CATEGORY_PRINT, 'bi-receipt', 'print'],
        'print.receipt_share' => ['Gửi lại bill', self::CATEGORY_PRINT, 'bi-send', 'print'],
        'print.prebill' => ['In tạm tính', self::CATEGORY_PRINT, 'bi-file-earmark-text', 'print'],

        'promotion.create' => ['Tạo khuyến mãi', self::CATEGORY_PROMOTION, 'bi-plus-circle', 'success'],
        'promotion.update' => ['Sửa khuyến mãi', self::CATEGORY_PROMOTION, 'bi-pencil-square', 'info'],
        'promotion.toggle' => ['Đổi trạng thái', self::CATEGORY_PROMOTION, 'bi-toggle-on', 'warning'],
        'promotion.duplicate' => ['Nhân bản khuyến mãi', self::CATEGORY_PROMOTION, 'bi-files', 'info'],
        'promotion.destroy' => ['Xóa khuyến mãi', self::CATEGORY_PROMOTION, 'bi-trash3', 'danger'],

        'modifier.group_create' => ['Tạo nhóm tùy chọn', self::CATEGORY_MODIFIER, 'bi-plus-circle', 'success'],
        'modifier.group_update' => ['Sửa nhóm tùy chọn', self::CATEGORY_MODIFIER, 'bi-pencil-square', 'info'],
        'modifier.group_toggle' => ['Đổi trạng thái nhóm tùy chọn', self::CATEGORY_MODIFIER, 'bi-toggle-on', 'warning'],
        'modifier.group_destroy' => ['Xóa nhóm tùy chọn', self::CATEGORY_MODIFIER, 'bi-trash3', 'danger'],

        'table.reconcile' => ['Đồng bộ trạng thái bàn', self::CATEGORY_SYSTEM, 'bi-arrow-repeat', 'warning'],

        'area.create' => ['Tạo khu vực', self::CATEGORY_TABLE, 'bi-plus-circle', 'success'],
        'area.update' => ['Sửa khu vực', self::CATEGORY_TABLE, 'bi-pencil-square', 'info'],
        'area.toggle' => ['Đổi trạng thái khu vực', self::CATEGORY_TABLE, 'bi-toggle-on', 'warning'],
        'area.destroy' => ['Xóa khu vực', self::CATEGORY_TABLE, 'bi-trash3', 'danger'],
        'table.create' => ['Tạo bàn', self::CATEGORY_TABLE, 'bi-plus-square', 'success'],
        'table.update' => ['Sửa bàn', self::CATEGORY_TABLE, 'bi-pencil-square', 'info'],
        'table.status' => ['Đổi trạng thái bàn', self::CATEGORY_TABLE, 'bi-bookmark', 'warning'],
        'table.toggle' => ['Bật/tạm ẩn bàn', self::CATEGORY_TABLE, 'bi-toggle-on', 'warning'],
        'table.destroy' => ['Xóa bàn', self::CATEGORY_TABLE, 'bi-trash3', 'danger'],
        'table.qr_print' => ['In mã QR bàn', self::CATEGORY_TABLE, 'bi-qr-code', 'print'],
        'table.qr_regenerate' => ['Tạo lại mã QR bàn', self::CATEGORY_TABLE, 'bi-arrow-repeat', 'warning'],

        'ingredient.create' => ['Tạo nguyên liệu', self::CATEGORY_INGREDIENT, 'bi-plus-circle', 'success'],
        'ingredient.update' => ['Sửa nguyên liệu', self::CATEGORY_INGREDIENT, 'bi-pencil-square', 'info'],
        'ingredient.status' => ['Đổi trạng thái nguyên liệu', self::CATEGORY_INGREDIENT, 'bi-toggle-on', 'warning'],
        'ingredient.destroy' => ['Xóa nguyên liệu', self::CATEGORY_INGREDIENT, 'bi-trash3', 'danger'],
        'ingredient.group_create' => ['Tạo nhóm nguyên liệu', self::CATEGORY_INGREDIENT, 'bi-plus-circle', 'success'],
        'ingredient.group_update' => ['Sửa nhóm nguyên liệu', self::CATEGORY_INGREDIENT, 'bi-pencil-square', 'info'],
        'ingredient.group_status' => ['Đổi trạng thái nhóm nguyên liệu', self::CATEGORY_INGREDIENT, 'bi-toggle-on', 'warning'],
        'ingredient.group_destroy' => ['Xóa nhóm nguyên liệu', self::CATEGORY_INGREDIENT, 'bi-trash3', 'danger'],
        'ingredient.unit_create' => ['Tạo đơn vị tính', self::CATEGORY_INGREDIENT, 'bi-rulers', 'success'],
        'ingredient.unit_update' => ['Sửa đơn vị tính', self::CATEGORY_INGREDIENT, 'bi-rulers', 'info'],
        'ingredient.unit_destroy' => ['Xóa đơn vị tính', self::CATEGORY_INGREDIENT, 'bi-trash3', 'danger'],

        'product.create' => ['Tạo sản phẩm', self::CATEGORY_PRODUCT, 'bi-plus-circle', 'success'],
        'product.update' => ['Sửa sản phẩm', self::CATEGORY_PRODUCT, 'bi-pencil-square', 'info'],
        'product.status' => ['Đổi trạng thái sản phẩm', self::CATEGORY_PRODUCT, 'bi-toggle-on', 'warning'],
        'product.destroy' => ['Xóa sản phẩm', self::CATEGORY_PRODUCT, 'bi-trash3', 'danger'],
        'product.archive' => ['Lưu trữ sản phẩm', self::CATEGORY_PRODUCT, 'bi-archive', 'danger'],
        'product.restore' => ['Khôi phục sản phẩm', self::CATEGORY_PRODUCT, 'bi-arrow-counterclockwise', 'success'],
        'product.variant_price' => ['Sửa giá biến thể', self::CATEGORY_PRODUCT, 'bi-cash-coin', 'warning'],
        'product.category_create' => ['Tạo danh mục món', self::CATEGORY_PRODUCT, 'bi-plus-circle', 'success'],
        'product.category_update' => ['Sửa danh mục món', self::CATEGORY_PRODUCT, 'bi-pencil-square', 'info'],
        'product.category_status' => ['Đổi trạng thái danh mục món', self::CATEGORY_PRODUCT, 'bi-toggle-on', 'warning'],
        'product.category_destroy' => ['Xóa danh mục món', self::CATEGORY_PRODUCT, 'bi-trash3', 'danger'],

        'stock.receipt' => ['Lập phiếu nhập kho', self::CATEGORY_STOCK, 'bi-box-arrow-in-down', 'success'],
        'stock.issue' => ['Lập phiếu xuất kho', self::CATEGORY_STOCK, 'bi-box-arrow-up', 'warning'],
        'stock.adjust' => ['Điều chỉnh tồn kho', self::CATEGORY_STOCK, 'bi-sliders', 'info'],

        'settings.update' => ['Cập nhật cấu hình', self::CATEGORY_SYSTEM, 'bi-sliders', 'info'],
        'settings.reset' => ['Khôi phục mặc định cấu hình', self::CATEGORY_SYSTEM, 'bi-arrow-counterclockwise', 'warning'],

        'system.request' => ['Thao tác khác', self::CATEGORY_SYSTEM, 'bi-activity', 'muted'],
    ];

    /** Vietnamese labels for meta keys shown as chips in the journal. */
    private const META_LABELS = [
        'code' => 'Mã',
        'unit' => 'Đơn vị',
        'units' => 'Số đơn vị',
        'refund_code' => 'Mã hoàn tiền',
        'reason' => 'Lý do',
        'refund_method' => 'Hình thức hoàn',
        'decision_note' => 'Ghi chú duyệt',
        'refund_total' => 'Đã hoàn',
        'quantity' => 'SL',
        'quantity_before' => 'SL trước',
        'note' => 'Ghi chú',
        'quantity_after' => 'SL sau',
        'unit_price' => 'Đơn giá',
        'product' => 'Sản phẩm',
        'variant' => 'Biến thể',
        'old_price' => 'Giá cũ',
        'new_price' => 'Giá mới',
        'orders' => 'Số đơn',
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
        'changed' => 'Đã sửa',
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
