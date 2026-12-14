<?php

namespace App\Modules\Product\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Order\Models\ProductCategory;
use App\Modules\Order\Support\CatalogHealth;
use App\Modules\Product\Requests\ProductCategoryRequest;
use App\Modules\Product\Support\ProductCategoryCsvImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Quản lý danh mục món (Trà sữa, Cà phê, Topping…) cho menu POS và menu QR. */
class ProductCategoryController extends Controller
{
    /** Max rows streamed to CSV so a wide-open filter cannot exhaust memory/time. */
    private const EXPORT_LIMIT = 20000;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $query = $this->buildQuery($filters);


        return view('product::categories.index', [
            'categories' => $query->get(),
            'filters' => $filters,
            'catalogHealth' => CatalogHealth::check(),
            'stats' => [
                'total' => ProductCategory::query()->count(),
                'active' => ProductCategory::query()->where('is_active', true)->count(),
                'empty' => ProductCategory::query()->doesntHave('products')->count(),
                'products' => \App\Modules\Order\Models\Product::query()->count(),
            ],
        ]);
    }

    /**
     * CSV export of the current filter (UTF-8 BOM + ";" for Vietnamese Excel).
     *
     * Đúng 5 cột của ProductCategoryCsvImporter (TEMPLATE_HEADERS) nên file
     * xuất ra nhập lại được qua trang Nhập CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->buildQuery($this->filters($request))->limit(self::EXPORT_LIMIT);

        $filename = 'danh-muc-mon-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map('csv_cell', ProductCategoryCsvImporter::TEMPLATE_HEADERS), ';');

            foreach ($query->cursor() as $category) {
                fputcsv($out, [
                    csv_cell($category->code),
                    csv_cell($category->name),
                    csv_cell($category->description),
                    (int) $category->sort_order,
                    csv_cell($category->is_active ? 'Đang hoạt động' : 'Tạm ẩn'),
                ], ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Resolve filters from the query string.
     *
     * @return array{q: string, state: string, sort: string}
     */
    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'priority'),
        ];
    }

    /** @param  array{q: string, state: string, sort: string}  $filters */
    private function buildQuery(array $filters): Builder
    {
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

        return match ($filters['sort']) {
            'name' => $query->orderBy('name'),
            'items' => $query->orderByDesc('products_count')->orderBy('name'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderBy('sort_order')->orderBy('name'),
        };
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

    /** Trang nhập danh mục món từ CSV (kèm tải file mẫu). */
    public function importForm(): View
    {
        return view('product::categories.import', [
            'result' => session('import_result'),
            'maxRows' => ProductCategoryCsvImporter::MAX_ROWS,
        ]);
    }

    /** Tải file CSV mẫu (UTF-8 BOM, dấu ";" để mở đúng trong Excel tiếng Việt). */
    public function importTemplate(): StreamedResponse
    {
        $rows = [
            ['', 'Trà sữa', 'Trà sữa truyền thống, trà sữa trân châu', '1', 'Đang hoạt động'],
            ['', 'Cà phê', 'Cà phê Việt Nam và cà phê máy', '2', 'Đang hoạt động'],
            ['', 'Topping', 'Trân châu, thạch, pudding…', '3', 'Tạm ẩn'],
        ];

        $headers = ProductCategoryCsvImporter::TEMPLATE_HEADERS;

        return response()->streamDownload(function () use ($headers, $rows) {
            echo "\xEF\xBB\xBF";

            $out = fopen('php://output', 'w');
            fputcsv($out, array_map('csv_cell', $headers), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map('csv_cell', $row), ';', '"', '');
            }

            fclose($out);
        }, 'mau-import-danh-muc-mon.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function importStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:2048'],
            'update_existing' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Vui lòng chọn file CSV cần nhập.',
            'file.file' => 'File tải lên không hợp lệ.',
            'file.extensions' => 'Chỉ chấp nhận file .csv hoặc .txt.',
            'file.max' => 'File CSV tối đa 2 MB.',
        ]);

        $importer = new ProductCategoryCsvImporter(
            updateExisting: $request->boolean('update_existing'),
        );

        try {
            $result = $importer->import($validated['file']);
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['file' => $e->getMessage()])
                ->withInput();
        }

        if ($result['created'] + $result['updated'] > 0) {
            ActivityLogger::log(
                'product.category_import',
                "Nhập CSV danh mục món: {$result['created']} mới, {$result['updated']} cập nhật",
                [
                    'meta' => [
                        'created' => $result['created'],
                        'updated' => $result['updated'],
                        'skipped' => $result['skipped'],
                        'file' => $validated['file']->getClientOriginalName(),
                    ],
                ]
            );
        }

        $message = "Đã nhập CSV: thêm mới {$result['created']} danh mục";
        if ($result['updated'] > 0) {
            $message .= ", cập nhật {$result['updated']}";
        }
        if ($result['skipped'] > 0) {
            $message .= ", bỏ qua {$result['skipped']} dòng lỗi";
        }

        return redirect()
            ->route('admin.products.categories.import')
            ->with('import_result', $result)
            ->with($result['skipped'] > 0 ? 'error' : 'status', $message.'.');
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
