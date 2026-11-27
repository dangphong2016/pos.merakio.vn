<?php

namespace App\Modules\Product\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Order\Models\ProductCategory;
use App\Modules\Product\Requests\ProductCategoryRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Quản lý danh mục món (Trà sữa, Cà phê, Topping…) cho menu POS và menu QR. */
class ProductCategoryController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'priority'),
        ];

        $query = ProductCategory::query()
            ->withCount('products')
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('description', 'like', $like);
                });
            })
            ->when($filters['state'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['state'] === 'inactive', fn ($query) => $query->where('is_active', false));

        $query = match ($filters['sort']) {
            'name' => $query->orderBy('name'),
            'items' => $query->orderByDesc('products_count')->orderBy('name'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderBy('sort_order')->orderBy('name'),
        };

        return view('product::categories.index', [
            'categories' => $query->get(),
            'filters' => $filters,
            'stats' => [
                'total' => ProductCategory::query()->count(),
                'active' => ProductCategory::query()->where('is_active', true)->count(),
                'empty' => ProductCategory::query()->doesntHave('products')->count(),
                'products' => \App\Modules\Order\Models\Product::query()->count(),
            ],
        ]);
    }

    public function create(): View
    {
        $category = new ProductCategory([
            'code' => '',
            'name' => '',
            'description' => '',
            'sort_order' => (int) ProductCategory::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);

        return view('product::categories.form', ['category' => $category]);
    }

    public function store(ProductCategoryRequest $request): RedirectResponse
    {
        $category = ProductCategory::create($request->validated());

        ActivityLogger::log('product.category_create', "Tạo danh mục món {$category->name}", [
            'subject' => $category,
            'meta' => ['code' => $category->code],
        ]);

        return redirect()
            ->route('admin.products.categories.index')
            ->with('status', "Đã tạo danh mục \"{$category->name}\".");
    }

    public function edit(ProductCategory $category): View
    {
        $category->loadCount('products');

        return view('product::categories.form', ['category' => $category]);
    }

    public function update(ProductCategoryRequest $request, ProductCategory $category): RedirectResponse
    {
        $category->update($request->validated());

        ActivityLogger::log('product.category_update', "Cập nhật danh mục món {$category->name}", [
            'subject' => $category,
            'meta' => ['code' => $category->code],
        ]);

        return redirect()
            ->route('admin.products.categories.index')
            ->with('status', "Đã lưu thay đổi cho danh mục \"{$category->name}\".");
    }

    public function status(Request $request, ProductCategory $category): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $category->update(['is_active' => (bool) $validated['is_active']]);

        ActivityLogger::log('product.category_status', ($category->is_active ? 'Bật' : 'Tạm ẩn')." danh mục {$category->name}", [
            'subject' => $category,
        ]);

        return back()->with(
            'status',
            ($category->is_active ? 'Đã bật' : 'Đã tạm ẩn')." danh mục \"{$category->name}\"."
        );
    }

    public function destroy(ProductCategory $category): RedirectResponse
    {
        // Đếm cả sản phẩm đã lưu trữ: chúng vẫn giữ product_category_id nên
        // xóa danh mục sẽ vi phạm khóa ngoại.
        $count = $category->products()->withTrashed()->count();

        if ($count > 0) {
            return back()->with(
                'error',
                "Không thể xóa \"{$category->name}\": danh mục đang chứa {$count} sản phẩm (kể cả đã lưu trữ). "
                .'Hãy chuyển sản phẩm sang danh mục khác hoặc tạm ẩn danh mục.'
            );
        }

        $name = $category->name;
        $category->delete();

        ActivityLogger::log('product.category_destroy', "Xóa danh mục món {$name}");

        return redirect()
            ->route('admin.products.categories.index')
            ->with('status', "Đã xóa danh mục \"{$name}\".");
    }
}
