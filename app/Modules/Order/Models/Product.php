<?php

namespace App\Modules\Order\Models;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Product\Models\ProductVariantRecipe;
use App\Modules\Product\Support\ImageStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Sản phẩm bán ra (món / đồ uống) — cũng là một mục trong menu POS.
 *
 * Ba dạng sản phẩm:
 * - recipe : pha chế từ nhiều nguyên liệu, mỗi biến thể có công thức riêng
 *            trong product_variant_recipes.
 * - direct : nhập sẵn bán nguyên (chai bia, lon nước, bánh…), không có công thức.
 * - none   : không quản lý kho (trà đá, đá lẻ…), không có công thức.
 */
class Product extends Model
{
    use SoftDeletes;

    public const TYPE_RECIPE = 'recipe';

    public const TYPE_DIRECT = 'direct';

    public const TYPE_NONE = 'none';

    /** @var array<string, array{label: string, icon: string, hint: string}> */
    public const TYPES = [
        self::TYPE_RECIPE => [
            'label' => 'Pha chế (recipe)',
            'icon' => 'bi-cup-straw',
            'hint' => 'Tạo từ nhiều nguyên liệu — khai báo công thức định lượng cho từng biến thể để trừ kho.',
        ],
        self::TYPE_DIRECT => [
            'label' => 'Bán trực tiếp (direct)',
            'icon' => 'bi-box-seam',
            'hint' => 'Nhập sẵn và bán nguyên chai/lon/hộp — chỉ quản lý tồn kho theo số lượng bán.',
        ],
        self::TYPE_NONE => [
            'label' => 'Không quản kho (none)',
            'icon' => 'bi-dash-circle',
            'hint' => 'Không cần theo dõi nguyên liệu hay tồn kho (trà đá, đá lẻ, phụ thu…).',
        ],
    ];

    protected $table = 'products';

    protected $fillable = [
        'code', 'name', 'product_category_id', 'type', 'image',
        'description', 'sort_order', 'is_active', 'stock_quantity', 'low_stock_threshold',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'stock_quantity' => 'decimal:2',
            'low_stock_threshold' => 'decimal:2',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Toàn bộ dòng công thức của mọi biến thể (chỉ dùng để đếm/thống kê). */
    public function recipes(): HasManyThrough
    {
        return $this->hasManyThrough(
            ProductVariantRecipe::class,
            ProductVariant::class,
            'product_id',
            'product_variant_id'
        );
    }

    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'product_modifier_group')
            ->withPivot('sort_order')
            ->withTimestamps()
            ->orderByPivot('sort_order')
            ->orderBy('modifier_groups.id');
    }

    public function isRecipe(): bool
    {
        return $this->type === self::TYPE_RECIPE;
    }

    public function isDirect(): bool
    {
        return $this->type === self::TYPE_DIRECT;
    }

    /** Accessor để Blade dùng $product->is_recipe (không có cột trong DB). */
    public function getIsRecipeAttribute(): bool
    {
        return $this->isRecipe();
    }

    public function isNone(): bool
    {
        return $this->type === self::TYPE_NONE;
    }

    public function getIsDirectAttribute(): bool
    {
        return $this->isDirect();
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type]['label'] ?? (string) $this->type;
    }

    public function getTypeIconAttribute(): string
    {
        return self::TYPES[$this->type]['icon'] ?? 'bi-question-circle';
    }

    public function getTypeShortLabelAttribute(): string
    {
        return match ($this->type) {
            self::TYPE_RECIPE => 'Pha chế',
            self::TYPE_DIRECT => 'Bán trực tiếp',
            self::TYPE_NONE => 'Không quản kho',
            default => (string) $this->type,
        };
    }

    /** URL ảnh đầy đủ theo cấu hình upload. */
    public function getImageUrlAttribute(): ?string
    {
        return ImageStore::url($this->image, ImageStore::KIND_PRODUCT);
    }

    /** Khoảng giá bán của các biến thể đang bật: [min, max]. */
    public function getPriceRangeAttribute(): array
    {
        $prices = $this->variants
            ->where('is_active', true)
            ->pluck('price')
            ->map(fn ($price) => (float) $price);

        if ($prices->isEmpty()) {
            return [0.0, 0.0];
        }

        return [(float) $prices->min(), (float) $prices->max()];
    }

    public function getPriceLabelAttribute(): string
    {
        [$min, $max] = $this->price_range;

        if ($min <= 0 && $max <= 0) {
            return '—';
        }

        return $min === $max ? vnd($min) : vnd($min).' – '.vnd($max);
    }

    /** Tồn kho hiển thị cho sản phẩm bán trực tiếp (direct), đơn vị "phần". */
    public function getStockLabelAttribute(): string
    {
        return Ingredient::formatQuantity($this->stock_quantity, 2).' phần';
    }

    public function getIsLowStockAttribute(): bool
    {
        $threshold = (float) $this->low_stock_threshold;

        return $threshold > 0 && (float) $this->stock_quantity <= $threshold;
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}
