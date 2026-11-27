<?php

namespace App\Modules\Stock\Models;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockIssueItem extends Model
{
    public const TYPE_INGREDIENT = 'ingredient';

    public const TYPE_PRODUCT = 'product';

    protected $table = 'stock_issue_items';

    protected $fillable = [
        'stock_issue_id', 'item_type', 'ingredient_id', 'product_id',
        'unit_id', 'unit_name', 'quantity', 'conversion_factor',
        'base_quantity', 'unit_cost', 'line_total', 'note',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'conversion_factor' => 'decimal:4',
            'base_quantity' => 'decimal:4',
            'unit_cost' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(StockIssue::class, 'stock_issue_id');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function getItemNameAttribute(): string
    {
        return (string) ($this->item_type === self::TYPE_INGREDIENT
            ? ($this->ingredient?->name ?? '—')
            : ($this->product?->name ?? '—'));
    }

    public function getQuantityLabelAttribute(): string
    {
        return \App\Modules\Ingredient\Models\Ingredient::formatQuantity($this->quantity, 4)
            .' '.($this->unit_name ?? '');
    }

    public function getInputUnitCostAttribute(): float
    {
        return round((float) $this->unit_cost * (float) $this->conversion_factor, 2);
    }
}
