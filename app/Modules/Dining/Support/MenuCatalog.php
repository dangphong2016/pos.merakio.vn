<?php

namespace App\Modules\Dining\Support;

use App\Modules\Order\Models\ProductCategory;
use App\Modules\Product\Support\ImageStore;

/**
 * Danh mục món cho menu QR công khai: chỉ món đang bán, kèm biến thể và
 * nhóm tùy chọn đang bật. Giá là số nguyên VND, giao diện tự định dạng.
 */
class MenuCatalog
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function make(): array
    {
        $categories = ProductCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->with([
                'products' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('name'),
                'products.variants' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('sort_order'),
                'products.modifierGroups' => fn ($query) => $query->where('is_active', true),
                'products.modifierGroups.modifiers' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('sort_order'),
            ])
            ->get();

        return $categories
            ->map(function (ProductCategory $category) {
                $products = $category->products
                    ->filter(fn ($product) => $product->variants->isNotEmpty())
                    ->map(fn ($product) => [
                        'id' => $product->id,
                        'name' => $product->name,
                        'image' => ImageStore::url($product->image, ImageStore::KIND_PRODUCT),
                        'description' => $product->description,
                        'variants' => $product->variants->map(fn ($variant) => [
                            'id' => $variant->id,
                            'name' => $variant->name,
                            'price' => (float) $variant->price,
                        ])->values(),
                        'modifier_groups' => $product->modifierGroups->map(fn ($group) => [
                            'id' => $group->id,
                            'name' => $group->name,
                            'selection_type' => $group->selection_type,
                            'min_select' => (int) $group->min_select,
                            'max_select' => (int) $group->max_select,
                            'modifiers' => $group->modifiers->map(fn ($modifier) => [
                                'id' => $modifier->id,
                                'name' => $modifier->name,
                                'price' => (float) $modifier->price,
                                'is_default' => (bool) $modifier->is_default,
                            ])->values(),
                        ])->values(),
                    ])->values();

                return [
                    'id' => $category->id,
                    'name' => $category->name,
                    'products' => $products,
                ];
            })
            ->filter(fn (array $category) => $category['products']->isNotEmpty())
            ->values()
            ->all();
    }
}
