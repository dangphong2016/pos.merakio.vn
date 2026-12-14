<?php

namespace App\Modules\Product\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Order\Models\Product;
use App\Modules\Order\Models\ProductCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Xem công thức pha chế (chỉ đọc).
 *
 * Trang này KHÔNG có tạo/sửa/xoá: chỉ đọc dữ liệu đã khai báo trong module Product
 * để nhân viên tra cứu theo luồng Sản phẩm → Biến thể & công thức → Nguyên liệu +
 * định lượng + ghi chú công thức. Dữ liệu lấy từ products (type=recipe),
 * product_variants, product_variant_recipes, ingredients/units.
 */
class RecipeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'category' => (int) $request->query('category', 0),
            'product' => (int) $request->query('product', 0),
        ];

        $products = Product::query()
            ->where('type', Product::TYPE_RECIPE)
            ->with([
                'category',
                'variants' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id'),
                'variants.recipes.ingredient.baseUnit',
                'variants.recipes.ingredient.group',
                'variants.recipes.unit',
            ])
            ->when($filters['q'] !== '', function (Builder $query) use ($filters) {
                $term = '%'.$filters['q'].'%';
                $query->where(function (Builder $inner) use ($term) {
                    $inner->where('name', 'like', $term)->orWhere('code', 'like', $term);
                });
            })
            ->when($filters['category'] > 0, fn (Builder $query) => $query->where('product_category_id', $filters['category']))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $variantTotal = 0;
        $lineTotal = 0;
        $ingredientIds = [];

        foreach ($products as $product) {
            $variantTotal += $product->variants->count();

            foreach ($product->variants as $variant) {
                $lineTotal += $variant->recipes->count();

                foreach ($variant->recipes as $recipe) {
                    $ingredientIds[(int) $recipe->ingredient_id] = true;
                }
            }
        }

        $stats = [
            'products' => $products->count(),
            'variants' => $variantTotal,
            'ingredients' => count($ingredientIds),
            'lines' => $lineTotal,
        ];

        // Danh mục chỉ hiện những danh mục thật sự có món pha chế, giữ thứ tự hiển thị.
        $categories = ProductCategory::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $hasFilters = $filters['q'] !== '' || $filters['category'] > 0;

        return view('product::recipe.index', [
            'products' => $products,
            'categories' => $categories,
            'filters' => $filters,
            'stats' => $stats,
            'hasFilters' => $hasFilters,
        ]);
    }
}
