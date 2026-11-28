<?php

namespace App\Modules\Order\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;

/**
 * Yêu cầu hoàn tiền cho một đơn đã thanh toán.
 *
 * Nhân viên tạo yêu cầu (kèm lý do), quản lý/admin duyệt. Khi duyệt, số tiền
 * được cộng vào orders.refunded_amount; hoàn đủ tiền thì đơn gốc chuyển sang
 * trạng thái "refunded" nhưng toàn bộ món/hoá đơn gốc vẫn được giữ nguyên.
 */
class OrderRefund extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const METHOD_CASH = 'cash';

    public const METHOD_TRANSFER = 'transfer';

    protected $fillable = [
        'code', 'order_id', 'amount', 'method', 'reason', 'status',
        'requested_by', 'approved_by', 'requested_at', 'decided_at', 'decision_note',
        'points_restored', 'points_reversed', 'loyalty_applied_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
            'points_restored' => 'integer',
            'points_reversed' => 'integer',
            'loyalty_applied_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Chờ duyệt',
            self::STATUS_APPROVED => 'Đã hoàn tiền',
            self::STATUS_REJECTED => 'Từ chối',
            default => $this->status,
        };
    }

    public function getMethodLabelAttribute(): string
    {
        return $this->method === self::METHOD_TRANSFER ? 'Chuyển khoản' : 'Tiền mặt';
    }

    /** Mã yêu cầu dạng RF-251125-0001. */
    public static function generateCode(): string
    {
        $prefix = 'RF-'.now()->format('ymd').'-';

        $lastToday = static::query()
            ->where('code', 'like', $prefix.'%')
            ->orderByDesc('code')
            ->value('code');

        $next = $lastToday ? ((int) substr($lastToday, -4)) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Tạo yêu cầu kèm mã, tự sinh lại nếu hai request đua nhau trùng mã.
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

    protected static function isDuplicateCode(QueryException $e): bool
    {
        $sqlState = (string) (($e->errorInfo[0] ?? null) ?: $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000'
            && ($driverCode === 1062 || str_contains($e->getMessage(), 'order_refunds_code_unique'));
    }
}
