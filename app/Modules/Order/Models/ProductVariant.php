<?php

namespace App\Modules\Order\Models;

use App\Modules\Product\Models\ProductVariantRecipe;
use App\Modules\Product\Support\ImageStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Biến thể sản phẩm (size M / S / L, nóng / đá…).
 *
 * Mỗi sản phẩm phải có tối thiểu một biến thể — giá bán và công thức
 * định lượng được khai báo theo từng biến thể.
 */
class ProductVariant extends Model
{
    use SoftDeletes;

    protected $table = 'product_variants';

    protected $fillable = ['product_id', 'name', 'price', 'image', 'recipe_note', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function recipes(): HasMany
    {
        return $this->hasMany(ProductVariantRecipe::class, 'product_variant_id')
            ->orderBy('id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return ImageStore::url($this->image, ImageStore::KIND_VARIANT);
    }

    public function getPriceLabelAttribute(): string
    {
        return vnd($this->price);
    }

    /** Giá vốn tạm tính từ công thức (chỉ có ý nghĩa với sản phẩm dạng recipe). */
    public function getCostEstimateAttribute(): float
    {
        $cost = 0.0;

        foreach ($this->recipes as $recipe) {
            $cost += (float) $recipe->base_quantity * (float) ($recipe->ingredient?->reference_price ?? 0);
        }

        return $cost;
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}
