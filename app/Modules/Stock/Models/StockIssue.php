<?php

namespace App\Modules\Stock\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;

/**
 * Phiếu xuất kho chủ động (hủy nguyên liệu, hao hụt, chuyển quầy bar...).
 * Xuất kho do bán hàng được ghi thẳng vào stock_movements với source = sale.
 */
class StockIssue extends Model
{
    public const REASON_EXPIRED = 'expired';
    public const REASON_DAMAGED = 'damaged';
    public const REASON_INTERNAL = 'internal';
    public const REASON_SAMPLE = 'sample';
    public const REASON_OTHER = 'other';

    public const REASONS = [
        self::REASON_EXPIRED => 'Hết hạn sử dụng',
        self::REASON_DAMAGED => 'Hư hỏng / vỡ',
        self::REASON_INTERNAL => 'Dùng nội bộ / chuyển quầy',
        self::REASON_SAMPLE => 'Pha thử / mẫu',
        self::REASON_OTHER => 'Lý do khác',
    ];

    protected $table = 'stock_issues';

    protected $fillable = [
        'code', 'warehouse_id', 'reason', 'issue_date', 'note',
        'total_quantity', 'total_amount', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'total_quantity' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockIssueItem::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getReasonLabelAttribute(): string
    {
        return self::REASONS[$this->reason] ?? ($this->reason ?: '—');
    }

    /** Mã phiếu dạng PXK-251126-0001. */
    public static function generateCode(): string
    {
        $prefix = 'PXK-'.now()->format('ymd').'-';

        $lastToday = static::query()
            ->where('code', 'like', $prefix.'%')
            ->orderByDesc('code')
            ->value('code');

        $next = $lastToday ? ((int) substr($lastToday, -4)) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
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
            && ($driverCode === 1062 || str_contains($e->getMessage(), 'stock_issues_code_unique'));
    }
}
