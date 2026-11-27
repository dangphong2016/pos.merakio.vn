<?php

namespace App\Modules\Stock\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;

/**
 * Phiếu nhập kho (đầu phiếu). Chi tiết từng nguyên liệu / sản phẩm nằm ở
 * stock_receipt_items; mỗi dòng sinh một bản ghi stock_movements.
 *
 * Phiếu đã lập là chứng từ bất biến: không sửa/xóa để nhật ký kho luôn khớp.
 */
class StockReceipt extends Model
{
    protected $table = 'stock_receipts';

    protected $fillable = [
        'code', 'warehouse_id', 'supplier_id', 'supplier', 'receipt_date',
        'note', 'total_quantity', 'total_amount', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'receipt_date' => 'date',
            'total_quantity' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockReceiptItem::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function supplierModel(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getSupplierNameAttribute(): string
    {
        return (string) ($this->supplierModel?->name ?? $this->supplier ?? '—');
    }

    /** Mã phiếu dạng PNK-251126-0001. */
    public static function generateCode(): string
    {
        $prefix = 'PNK-'.now()->format('ymd').'-';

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
            && ($driverCode === 1062 || str_contains($e->getMessage(), 'stock_receipts_code_unique'));
    }
}
