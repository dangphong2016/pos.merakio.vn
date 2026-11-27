<?php

namespace App\Modules\Ingredient\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Nguyên liệu pha chế (đường, sữa, trà, topping...).
 *
 * Tồn kho (stock_quantity) và giá tham chiếu (reference_price) luôn tính theo
 * đơn vị cơ sở (unit_id). Các đơn vị khác như kg, bao, thùng được khai báo
 * trong ingredient_units kèm conversion_factor để quy đổi.
 */
class Ingredient extends Model
{
    protected $table = 'ingredients';

    protected $fillable = [
        'code', 'name', 'ingredient_group_id', 'unit_id',
        'reference_price', 'stock_quantity', 'low_stock_threshold', 'note', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'reference_price' => 'decimal:2',
            'stock_quantity' => 'decimal:2',
            'low_stock_threshold' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(IngredientGroup::class, 'ingredient_group_id');
    }

    /** Đơn vị cơ sở: mọi tồn kho và giá đều quy về đơn vị này. */
    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function conversions(): HasMany
    {
        return $this->hasMany(IngredientUnit::class);
    }

    /** Đơn vị quy đổi mặc định (dùng để hiển thị tồn kho thân thiện). */
    public function defaultConversion(): HasOne
    {
        return $this->hasOne(IngredientUnit::class)->where('is_default', true);
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }

    /** Định dạng số lượng: bỏ đuôi 0 thừa, dùng dấu phẩy thập phân. */
    public static function formatQuantity(float|int|string|null $value, int $decimals = 2): string
    {
        $number = (float) $value;
        $formatted = number_format($number, $decimals, ',', '.');

        if (str_contains($formatted, ',')) {
            $formatted = rtrim(rtrim($formatted, '0'), ',');
        }

        return $formatted;
    }

    /** Tồn kho theo đơn vị cơ sở, kèm ký hiệu: "6.000,01 g". */
    public function getStockLabelAttribute(): string
    {
        return trim(self::formatQuantity($this->stock_quantity).' '.$this->unitSymbol);
    }

    public function getUnitSymbolAttribute(): string
    {
        return (string) ($this->baseUnit?->symbol ?? '');
    }

    /** Giá tham chiếu trên 1 đơn vị cơ sở: "25đ/g". */
    public function getPriceLabelAttribute(): string
    {
        return vnd($this->reference_price).'/'.($this->unitSymbol !== '' ? $this->unitSymbol : 'đv');
    }

    /** Giá trị tồn kho tạm tính theo giá tham chiếu. */
    public function getStockValueAttribute(): float
    {
        return (float) $this->stock_quantity * (float) $this->reference_price;
    }

    /** Tồn kho đã chạm ngưỡng cảnh báo (ngưỡng 0 = tắt cảnh báo). */
    public function getIsLowStockAttribute(): bool
    {
        $threshold = (float) $this->low_stock_threshold;

        return $threshold > 0 && (float) $this->stock_quantity <= $threshold;
    }

    /** Tồn kho hiển thị theo đơn vị mặc định khi có khai báo quy đổi. */
    public function getDisplayStockAttribute(): array
    {
        $conversion = $this->defaultConversionValue();

        if ($conversion && (float) $conversion->conversion_factor > 0) {
            return [
                'quantity' => self::formatQuantity($conversion->fromBase($this->stock_quantity)),
                'unit' => (string) ($conversion->unit?->symbol ?? ''),
                'is_base' => (int) $conversion->unit_id === (int) $this->unit_id,
                'base_label' => $this->stock_label,
            ];
        }

        return [
            'quantity' => self::formatQuantity($this->stock_quantity),
            'unit' => $this->unitSymbol,
            'is_base' => true,
            'base_label' => $this->stock_label,
        ];
    }

    /** Tìm dòng quy đổi của một đơn vị trong tập đã nạp. */
    public function conversionFor(int $unitId): ?IngredientUnit
    {
        return $this->conversions->firstWhere('unit_id', $unitId);
    }

    private function defaultConversionValue(): ?IngredientUnit
    {
        return $this->conversions()->with('unit')->where('is_default', true)->first();
    }
}
