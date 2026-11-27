<?php

namespace App\Modules\Stock\Models;

use App\Models\User;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nhật ký biến động kho — append-only.
 *
 * Mỗi dòng là một thay đổi tồn của đúng một nguyên liệu (đơn vị cơ sở) hoặc
 * một sản phẩm direct (đơn vị sản phẩm), kèm số dư sau giao dịch. Nhờ vậy có
 * thể tra cứu "vì sao tồn kho thay đổi" cho từng mặt hàng.
 */
class StockMovement extends Model
{
    public const TYPE_INGREDIENT = 'ingredient';

    public const TYPE_PRODUCT = 'product';

    public const DIRECTION_IN = 'in';

    public const DIRECTION_OUT = 'out';

    public const SOURCE_PURCHASE = 'purchase';
    public const SOURCE_ISSUE = 'issue';
    public const SOURCE_SALE = 'sale';
    public const SOURCE_REFUND = 'refund';
    public const SOURCE_ADJUST = 'adjust';
    public const SOURCE_OPENING = 'opening';

    public const SOURCES = [
        self::SOURCE_PURCHASE => ['label' => 'Nhập kho', 'icon' => 'bi-box-arrow-in-down', 'tone' => 'success'],
        self::SOURCE_ISSUE => ['label' => 'Xuất kho', 'icon' => 'bi-box-arrow-up', 'tone' => 'warning'],
        self::SOURCE_SALE => ['label' => 'Bán hàng', 'icon' => 'bi-bag-check', 'tone' => 'danger'],
        self::SOURCE_REFUND => ['label' => 'Hoàn trả đơn', 'icon' => 'bi-arrow-counterclockwise', 'tone' => 'info'],
        self::SOURCE_ADJUST => ['label' => 'Điều chỉnh', 'icon' => 'bi-sliders', 'tone' => 'secondary'],
        self::SOURCE_OPENING => ['label' => 'Tồn đầu kỳ', 'icon' => 'bi-flag', 'tone' => 'secondary'],
    ];

    protected $table = 'stock_movements';

    protected $fillable = [
        'warehouse_id', 'item_type', 'ingredient_id', 'product_id',
        'direction', 'source', 'source_type', 'source_id', 'source_code',
        'quantity', 'unit_id', 'unit_cost', 'amount', 'balance_after',
        'note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_cost' => 'decimal:2',
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:4',
            'created_at' => 'datetime',
        ];
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function scopeIngredient(Builder $query): Builder
    {
        return $query->where('item_type', self::TYPE_INGREDIENT);
    }

    public function scopeProduct(Builder $query): Builder
    {
        return $query->where('item_type', self::TYPE_PRODUCT);
    }

    public function getItemNameAttribute(): string
    {
        return (string) ($this->item_type === self::TYPE_INGREDIENT
            ? ($this->ingredient?->name ?? 'Nguyên liệu đã xóa')
            : ($this->product?->name ?? 'Sản phẩm đã xóa'));
    }

    public function getItemCodeAttribute(): string
    {
        return (string) ($this->item_type === self::TYPE_INGREDIENT
            ? ($this->ingredient?->code ?? '')
            : ($this->product?->code ?? ''));
    }

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCES[$this->source]['label'] ?? (string) $this->source;
    }

    public function getSourceIconAttribute(): string
    {
        return self::SOURCES[$this->source]['icon'] ?? 'bi-activity';
    }

    public function getSourceToneAttribute(): string
    {
        return self::SOURCES[$this->source]['tone'] ?? 'secondary';
    }

    public function getDirectionLabelAttribute(): string
    {
        return $this->direction === self::DIRECTION_IN ? 'Nhập' : 'Xuất';
    }

    /** Đơn vị hiển thị: ký hiệu đơn vị cơ sở, hoặc "phần" cho sản phẩm. */
    public function getUnitLabelAttribute(): string
    {
        if ($this->item_type === self::TYPE_PRODUCT) {
            return 'phần';
        }

        return (string) ($this->ingredient?->unitSymbol ?? '');
    }

    public function getQuantityLabelAttribute(): string
    {
        $number = \App\Modules\Ingredient\Models\Ingredient::formatQuantity($this->quantity, 4);

        return trim($number.' '.$this->unit_label);
    }

    public function getSignedQuantityAttribute(): float
    {
        return $this->direction === self::DIRECTION_IN ? (float) $this->quantity : -(float) $this->quantity;
    }

    public function isIn(): bool
    {
        return $this->direction === self::DIRECTION_IN;
    }
}
