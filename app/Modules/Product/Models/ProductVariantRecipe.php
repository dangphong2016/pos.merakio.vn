<?php

namespace App\Modules\Product\Models;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Ingredient\Models\Unit;
use App\Modules\Order\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Định lượng nguyên liệu trong công thức pha chế của một biến thể.
 *
 * - quantity      số lượng theo đơn vị đã chọn (unit_id).
 * - base_quantity số lượng đã quy về đơn vị cơ sở của nguyên liệu
 *                 (quantity × hệ số quy đổi trong ingredient_units).
 *
 * base_quantity dùng để trừ kho và tính giá vốn, vì giá tham chiếu của
 * nguyên liệu luôn tính trên 1 đơn vị cơ sở.
 */
class ProductVariantRecipe extends Model
{
    protected $table = 'product_variant_recipes';

    protected $fillable = [
        'product_variant_id', 'ingredient_id', 'unit_id',
        'quantity', 'base_quantity',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'base_quantity' => 'decimal:4',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class, 'ingredient_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    /** Giá vốn tạm tính của dòng nguyên liệu này (theo đơn vị cơ sở). */
    public function getLineCostAttribute(): float
    {
        return (float) $this->base_quantity * (float) ($this->ingredient?->reference_price ?? 0);
    }

    /** Nhãn định lượng hiển thị, ví dụ "15 g" hoặc "20 ml". */
    public function getQuantityLabelAttribute(): string
    {
        $number = rtrim(rtrim(number_format((float) $this->quantity, 4, ',', '.'), '0'), ',');

        return trim($number.' '.($this->unit?->symbol ?? ''));
    }
}
