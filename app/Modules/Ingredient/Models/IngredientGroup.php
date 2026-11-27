<?php

namespace App\Modules\Ingredient\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Nhóm nguyên liệu: Trà, Sữa, Đường, Topping, Trái cây, Bột pha chế...
 */
class IngredientGroup extends Model
{
    protected $table = 'ingredient_groups';

    protected $fillable = [
        'name', 'code', 'description', 'sort_order', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(Ingredient::class, 'ingredient_group_id');
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}
