<?php

namespace App\Modules\Ingredient\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Liên hệ giữa một nguyên liệu và một đơn vị tính.
 *
 * conversion_factor là số đơn vị cơ sở (ingredients.unit_id) tương ứng với
 * ĐÚNG 1 đơn vị này. Ví dụ đường có đơn vị cơ sở là gram:
 *   - kg  -> conversion_factor = 1000
 *   - bao -> conversion_factor = 5000 (1 bao = 5 kg)
 */
class IngredientUnit extends Model
{
    protected $table = 'ingredient_units';

    protected $fillable = [
        'ingredient_id', 'unit_id', 'conversion_factor', 'is_default',
    ];

    protected function casts(): array
    {
        return [
            'conversion_factor' => 'decimal:4',
            'is_default' => 'boolean',
        ];
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** Quy đổi số lượng theo đơn vị này về đơn vị cơ sở. */
    public function toBase(float|int|string $quantity): float
    {
        return (float) $quantity * (float) $this->conversion_factor;
    }

    /** Quy đổi số lượng từ đơn vị cơ sở sang đơn vị này. */
    public function fromBase(float|int|string $baseQuantity): float
    {
        $factor = (float) $this->conversion_factor;

        return $factor > 0 ? (float) $baseQuantity / $factor : 0.0;
    }

    /** Hệ số rút gọn để hiển thị: 1000.0000 -> "1.000". */
    public function getFactorLabelAttribute(): string
    {
        return Ingredient::formatQuantity($this->conversion_factor, 4);
    }
}
