<?php

namespace App\Modules\Promotion\Models;

use App\Modules\Order\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một dòng món thuộc chương trình khuyến mãi (bảng `promotion_items`).
 */
class PromotionItem extends Model
{
    protected $table = 'promotion_items';

    protected $fillable = ['promotion_id', 'product_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
