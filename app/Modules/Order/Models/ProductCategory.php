<?php

namespace App\Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Danh mục món (Trà sữa, Cà phê, Topping…) dùng cho menu POS và menu QR. */
class ProductCategory extends Model
{
    protected $table = 'product_categories';

    protected $fillable = ['code', 'name', 'description', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'product_category_id');
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}
