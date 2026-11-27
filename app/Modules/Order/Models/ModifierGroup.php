<?php

namespace App\Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModifierGroup extends Model
{
    protected $table = 'modifier_groups';

    public const TYPE_SINGLE = 'single';

    public const TYPE_MULTIPLE = 'multiple';

    protected $fillable = [
        'name', 'selection_type', 'min_select', 'max_select', 'sort_order', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_select' => 'integer',
            'max_select' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function modifiers(): HasMany
    {
        return $this->hasMany(Modifier::class)->orderBy('sort_order')->orderBy('id');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_modifier_group')
            ->withPivot('sort_order')
            ->withTimestamps();
    }

    public function isSingle(): bool
    {
        return $this->selection_type === self::TYPE_SINGLE;
    }

    /** Nhãn kiểu chọn hiển thị trên màn hình quản trị. */
    public function getTypeLabelAttribute(): string
    {
        return $this->isSingle() ? 'Chọn 1' : 'Chọn nhiều';
    }

    /** Diễn giải quy tắc chọn, ví dụ "Bắt buộc chọn 1" hoặc "Chọn 1 – 3". */
    public function getRuleLabelAttribute(): string
    {
        $min = (int) $this->min_select;
        $max = (int) $this->max_select;

        if ($this->isSingle()) {
            return $min >= 1 ? 'Bắt buộc chọn 1' : 'Chọn 1, không bắt buộc';
        }

        if ($max === 0) {
            return $min > 0 ? 'Chọn ít nhất '.$min : 'Chọn tùy ý';
        }

        if ($min === 0) {
            return 'Chọn tối đa '.$max;
        }

        return $min === $max ? 'Chọn đúng '.$min : 'Chọn '.$min.' – '.$max;
    }
}
