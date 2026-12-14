<?php

namespace App\Modules\Product\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\ModifierGroup;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\Product;
use App\Modules\Order\Models\ProductCategory;
use App\Modules\Order\Models\ProductVariant;
use App\Modules\Order\Support\CatalogHealth;
use App\Modules\Product\Models\ProductVariantRecipe;
use App\Modules\Product\Requests\ProductRequest;
use App\Modules\Product\Support\ImageStore;
use App\Modules\Product\Support\ProductCsvImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Quản trị sản phẩm (menu POS): thông tin món, biến thể, công thức pha chế
 * và nhóm tùy chọn đi kèm. Chỉ tài khoản role=admin được truy cập.
 */
class ProductController extends Controller
{
    private const PER_PAGE = 12;

    /** Max rows streamed to CSV so a wide-open filter cannot exhaust memory/time. */
    private const EXPORT_LIMIT = 20000;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $archived = $filters['state'] === 'archived';

        $products = $this->buildQuery($filters)->paginate(self::PER_PAGE)->withQueryString();

        $stats = [
            'total' => Product::query()->count(),
            'active' => Product::query()->where('is_active', true)->count(),
            'recipe' => Product::query()->where('type', Product::TYPE_RECIPE)->count(),
            'categories' => ProductCategory::query()->count(),
            'no_variant' => Product::query()->doesntHave('variants')->count(),
            'archived' => Product::onlyTrashed()->count(),
        ];

        $orderRefs = $this->orderReferenceCounts($products->getCollection()->pluck('id')->all());

        return view('product::index', [
            'products' => $products,
            'categories' => ProductCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'filters' => $filters,
            'stats' => $stats,
            'typeOptions' => Product::TYPES,
            'archived' => $archived,
            'orderRefs' => $orderRefs['orders'],
            'openRefs' => $orderRefs['open'],
            'catalogHealth' => CatalogHealth::check(),
        ]);
    }

    /**
     * CSV export of the current filter (UTF-8 BOM + ";" for Vietnamese Excel).
     *
     * Một dòng cho mỗi biến thể — đúng 11 cột của ProductCsvImporter
     * (ProductCsvImporter::TEMPLATE_HEADERS) nên file xuất ra nhập lại được
     * qua trang Nhập CSV. Sản phẩm chưa có biến thể vẫn xuất một dòng
     * (cột biến thể trống) để không bị sót khỏi danh sách.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $archived = $filters['state'] === 'archived';

        $query = $this->buildQuery($filters)->limit(self::EXPORT_LIMIT);

        $filename = 'san-pham-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query, $archived) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map('csv_cell', ProductCsvImporter::TEMPLATE_HEADERS), ';');

            foreach ($query->cursor() as $product) {
                $productRow = [
                    csv_cell($product->code),
                    csv_cell($product->name),
                    csv_cell($product->category?->name),
                    csv_cell($product->type_short_label),
                    csv_cell($product->description),
                    (int) $product->sort_order,
                    csv_cell($archived ? 'Đã lưu trữ' : ($product->is_active ? 'Đang bán' : 'Tạm ẩn')),
                ];

                $variants = $product->variants;

                if ($variants->isEmpty()) {
                    fputcsv($out, [...$productRow, csv_cell(''), '', csv_cell(''), csv_cell('')], ';');

                    continue;
                }

                foreach ($variants as $variant) {
                    $recipes = $variant->recipes
                        ->map(fn ($recipe) => trim($recipe->ingredient?->name.'='.$recipe->quantity_label))
                        ->filter(fn ($line) => $line !== '' && $line !== '=')
                        ->implode('; ');

                    fputcsv($out, [
                        ...$productRow,
                        csv_cell($variant->name),
                        (float) $variant->price,
                        csv_cell($variant->is_active ? 'Đang bán' : 'Tạm ẩn'),
                        csv_cell($recipes),
                    ], ';');
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Resolve filters from the query string.
     *
     * @return array{q: string, category: int, type: string, state: string, sort: string}
     */
    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'category' => (int) $request->query('category', 0),
            'type' => (string) $request->query('type', ''),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'newest'),
        ];
    }

    /** @param  array{q: string, category: int, type: string, state: string, sort: string}  $filters */
    private function buildQuery(array $filters): Builder
    {
        $archived = $filters['state'] === 'archived';

        // Sản phẩm đã lưu trữ chỉ hiển thị khi lọc state=archived.
        $query = $archived ? Product::onlyTrashed() : Product::query();

        $query = $query
            ->with([
                'category',
                'variants' => function ($relation) use ($archived) {
                    if ($archived) {
                        $relation->withTrashed();
                    }

                    $relation->orderBy('sort_order')->orderBy('id');
                },
                'variants.recipes.ingredient',
                'variants.recipes.unit',
            ])
            ->withCount(['variants' => function ($relation) use ($archived) {
                if ($archived) {
                    $relation->withTrashed();
                }
            }, 'recipes'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)->orWhere('code', 'like', $like);
                });
            })
            ->when($filters['category'] > 0, fn ($query) => $query->where('product_category_id', $filters['category']))
            ->when(array_key_exists($filters['type'], Product::TYPES), fn ($query) => $query->where('type', $filters['type']))
            ->when($filters['state'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['state'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($filters['state'] === 'no_variant', fn ($query) => $query->doesntHave('variants'));

        return match ($filters['sort']) {
            'name' => $query->orderBy('name'),
            'code' => $query->orderBy('code'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'variants' => $query->orderByDesc('variants_count')->orderBy('sort_order'),
            default => $query->orderBy('sort_order')->orderBy('id'),
        };
    }

    public function create(): View
    {
        $product = new Product([
            'code' => '',
            'name' => '',
            'product_category_id' => (int) (ProductCategory::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->value('id') ?? ProductCategory::query()->orderBy('sort_order')->value('id') ?? 0),
            'type' => Product::TYPE_RECIPE,
            'description' => '',
            'image' => null,
            'sort_order' => (int) Product::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);
        $product->setRelation('variants', collect());
        $product->setRelation('modifierGroups', collect());

        return $this->formView($product, [[
            'id' => null,
            'name' => '',
            'price' => 0,
            'image_url' => null,
            'remove_image' => false,
            'is_active' => true,
            'recipe_note' => '',
            'recipes' => [],
        ]]);
    }

    /** Trang nhập sản phẩm & biến thể từ CSV (kèm tải file mẫu). */
    public function importForm(): View
    {
        return view('product::import', [
            'result' => session('import_result'),
            'maxRows' => ProductCsvImporter::MAX_ROWS,
            'categories' => ProductCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'sampleIngredient' => Ingredient::query()
                ->with('baseUnit')
                ->where('is_active', true)
                ->orderBy('name')
                ->first(),
        ]);
    }

    /** Tải file CSV mẫu (UTF-8 BOM, dấu ";" để mở đúng trong Excel tiếng Việt). */
    public function importTemplate(): StreamedResponse
    {
        $categoryName = ProductCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->value('name')
            ?? ProductCategory::query()->orderBy('sort_order')->value('name')
            ?? 'Trà sữa';

        $ingredient = Ingredient::query()
            ->with('baseUnit')
            ->where('is_active', true)
            ->orderBy('name')
            ->first()
            ?? Ingredient::query()->with('baseUnit')->orderBy('name')->first();

        $recipe = '';

        if ($ingredient) {
            $symbol = (string) ($ingredient->baseUnit?->symbol ?? '');
            $recipe = trim($ingredient->name.'=10 '.$symbol);
        }

        $recipeType = $recipe !== '' ? 'Pha chế' : 'Không quản kho';

        $rows = [
            ['', 'Trà sữa trân châu', $categoryName, $recipeType, 'Trà sữa truyền thống', '1', 'Đang bán', 'Size M', '35000', 'Đang bán', $recipe],
            ['', 'Trà sữa trân châu', $categoryName, $recipeType, '', '1', 'Đang bán', 'Size L', '45000', 'Đang bán', $recipe],
            ['', 'Trà đá', $categoryName, 'Không quản kho', '', '2', 'Đang bán', 'Ly', '5000', 'Đang bán', ''],
            ['', 'Bia lon', $categoryName, 'Bán trực tiếp', '', '3', 'Đang bán', 'Lon', '20000', 'Đang bán', ''],
        ];

        $headers = ProductCsvImporter::TEMPLATE_HEADERS;

        return response()->streamDownload(function () use ($headers, $rows) {
            echo "\xEF\xBB\xBF";

            $out = fopen('php://output', 'w');
            fputcsv($out, array_map('csv_cell', $headers), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map('csv_cell', $row), ';', '"', '');
            }

            fclose($out);
        }, 'mau-import-san-pham.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function importStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:2048'],
            'update_existing' => ['nullable', 'boolean'],
            'auto_create_category' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Vui lòng chọn file CSV cần nhập.',
            'file.file' => 'File tải lên không hợp lệ.',
            'file.extensions' => 'Chỉ chấp nhận file .csv hoặc .txt.',
            'file.max' => 'File CSV tối đa 2 MB.',
        ]);

        $importer = new ProductCsvImporter(
            autoCreateCategory: $request->boolean('auto_create_category'),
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
                'product.import',
                "Nhập CSV sản phẩm: {$result['created']} mới, {$result['updated']} cập nhật, {$result['variants']} biến thể",
                [
                    'meta' => [
                        'created' => $result['created'],
                        'updated' => $result['updated'],
                        'variants' => $result['variants'],
                        'skipped' => $result['skipped'],
                        'file' => $validated['file']->getClientOriginalName(),
                    ],
                ]
            );
        }

        $message = "Đã nhập CSV: thêm mới {$result['created']} sản phẩm";
        if ($result['updated'] > 0) {
            $message .= ", cập nhật {$result['updated']}";
        }
        $message .= ", {$result['variants']} biến thể";
        if ($result['skipped'] > 0) {
            $message .= ", bỏ qua {$result['skipped']} dòng lỗi";
        }

        return redirect()
            ->route('admin.products.import')
            ->with('import_result', $result)
            ->with($result['skipped'] > 0 ? 'error' : 'status', $message.'.');
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $uploads = $this->uploadFiles($request, $data['variants']);

        try {
            $ingredients = Ingredient::query()->with('conversions')->get()->keyBy('id');
            $toDelete = [];

            $product = DB::transaction(function () use ($data, $uploads, $ingredients, &$toDelete) {
                $product = Product::create([
                    'code' => $data['code'],
                    'name' => $data['name'],
                    'product_category_id' => $data['product_category_id'],
                    'type' => $data['type'],
                    'image' => $uploads['product'] ?? null,
                    'description' => $data['description'] ?: null,
                    'sort_order' => $data['sort_order'],
                    'is_active' => $data['is_active'],
                ]);

                $this->syncVariants($product, $data['variants'], $uploads['variants'] ?? [], $ingredients, $toDelete);
                $this->syncModifiers($product, $data['modifier_groups'] ?? []);

                return $product;
            });
        } catch (Throwable $e) {
            ImageStore::delete($uploads['product'] ?? null);
            foreach ($uploads['variants'] ?? [] as $path) {
                ImageStore::delete($path);
            }

            throw $e;
        }

        foreach ($toDelete as $path) {
            ImageStore::delete($path);
        }

        ActivityLogger::log('product.create', "Tạo sản phẩm {$product->name}", [
            'subject' => $product,
            'meta' => [
                'code' => $product->code,
                'type' => $product->type_short_label,
                'variants' => $product->variants()->count(),
            ],
        ]);

        return redirect()
            ->route('admin.products.index')
            ->with('status', "Đã tạo sản phẩm \"{$product->name}\" với {$product->variants()->count()} biến thể.");
    }

    public function edit(Product $product): View
    {
        $product->load([
            'category',
            'variants' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id'),
            'variants.recipes.ingredient',
            'variants.recipes.unit',
            'modifierGroups',
        ]);

        $rows = $product->variants->map(fn (ProductVariant $variant) => [
            'id' => $variant->id,
            'name' => $variant->name,
            'price' => (float) $variant->price,
            'image_url' => $variant->image_url,
            'remove_image' => false,
            'is_active' => (bool) $variant->is_active,
            'recipe_note' => (string) ($variant->recipe_note ?? ''),
            'recipes' => $variant->recipes->map(fn (ProductVariantRecipe $recipe) => [
                'ingredient_id' => $recipe->ingredient_id,
                'unit_id' => $recipe->unit_id,
                'quantity' => (float) $recipe->quantity,
            ])->values()->all(),
        ])->values()->all();

        if ($rows === []) {
            $rows = [[
                'id' => null,
                'name' => '',
                'price' => 0,
                'image_url' => null,
                'remove_image' => false,
                'is_active' => true,
                'recipe_note' => '',
                'recipes' => [],
            ]];
        }

        return $this->formView($product, $rows);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();
        $product->load('variants');
        $uploads = $this->uploadFiles($request, $data['variants']);

        $oldImage = $product->image;
        $newImage = $oldImage;

        if (! empty($uploads['product'])) {
            $newImage = $uploads['product'];
        } elseif (! empty($data['remove_image'])) {
            $newImage = null;
        }

        try {
            $ingredients = Ingredient::query()->with('conversions')->get()->keyBy('id');
            $toDelete = [];

            DB::transaction(function () use ($product, $data, $uploads, $ingredients, $newImage, &$toDelete) {
                $product->update([
                    'code' => $data['code'],
                    'name' => $data['name'],
                    'product_category_id' => $data['product_category_id'],
                    'type' => $data['type'],
                    'image' => $newImage,
                    'description' => $data['description'] ?: null,
                    'sort_order' => $data['sort_order'],
                    'is_active' => $data['is_active'],
                ]);

                $this->syncVariants($product, $data['variants'], $uploads['variants'] ?? [], $ingredients, $toDelete);
                $this->syncModifiers($product, $data['modifier_groups'] ?? []);
            });
        } catch (Throwable $e) {
            ImageStore::delete($uploads['product'] ?? null);
            foreach ($uploads['variants'] ?? [] as $path) {
                ImageStore::delete($path);
            }

            throw $e;
        }

        if ($oldImage !== $newImage) {
            ImageStore::delete($oldImage);
        }

        foreach ($toDelete as $path) {
            ImageStore::delete($path);
        }

        ActivityLogger::log('product.update', "Cập nhật sản phẩm {$product->name}", [
            'subject' => $product,
            'meta' => [
                'code' => $product->code,
                'type' => $product->type_short_label,
                'variants' => $product->variants()->count(),
            ],
        ]);

        return redirect()
            ->route('admin.products.index')
            ->with('status', "Đã lưu thay đổi cho sản phẩm \"{$product->name}\".");
    }

    public function status(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $product->update(['is_active' => (bool) $validated['is_active']]);

        ActivityLogger::log('product.status', ($product->is_active ? 'Bật' : 'Tạm ẩn')." sản phẩm {$product->name}", [
            'subject' => $product,
            'meta' => ['status' => $product->is_active ? 'Đang bán' : 'Tạm ẩn'],
        ]);

        return back()->with(
            'status',
            ($product->is_active ? 'Đã bật bán' : 'Đã tạm ẩn')." sản phẩm \"{$product->name}\"."
        );
    }

    /**
     * Cập nhật nhanh giá một biến thể ngay trên trang danh sách (AJAX).
     */
    public function updateVariantPrice(Request $request, Product $product, ProductVariant $variant): JsonResponse
    {
        abort_unless((int) $variant->product_id === (int) $product->id, 404);

        $validated = $request->validate([
            'price' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);

        $oldPrice = (float) $variant->price;
        $newPrice = (float) $validated['price'];

        if (abs($newPrice - $oldPrice) < 0.005) {
            return response()->json([
                'ok' => true,
                'unchanged' => true,
                'price' => $oldPrice,
                'price_label' => vnd($oldPrice),
            ]);
        }

        $variant->update(['price' => $newPrice]);

        ActivityLogger::log(
            'product.variant_price',
            "Cập nhật giá biến thể {$variant->name} của {$product->name}: ".vnd($oldPrice).' → '.vnd($newPrice),
            [
                'subject' => $variant,
                'amount' => $newPrice,
                'meta' => [
                    'product' => $product->name,
                    'variant' => $variant->name,
                    'old_price' => vnd($oldPrice),
                    'new_price' => vnd($newPrice),
                ],
            ],
        );

        return response()->json([
            'ok' => true,
            'price' => $newPrice,
            'price_label' => vnd($newPrice),
            'old_price' => $oldPrice,
            'old_price_label' => vnd($oldPrice),
        ]);
    }

    /**
     * Lưu trữ sản phẩm (soft delete) thay vì xóa vĩnh viễn.
     *
     * Chặn khi sản phẩm còn nằm trong đơn chưa thanh toán: các thao tác sửa/
     * xóa món của đơn đó cần product_variant_id còn sống. Đơn đã thanh toán/
     * đã hủy chỉ cần snapshot name + unit_price trong order_items.
     */
    public function destroy(Product $product): RedirectResponse
    {
        $product->load(['variants' => fn ($query) => $query->withTrashed()]);

        $name = $product->name;
        $variantIds = $product->variants->pluck('id')->all();
        $refs = $this->orderReferenceCounts([(int) $product->id]);
        $openOrders = $refs['open'][$product->id] ?? 0;

        if ($openOrders > 0) {
            return back()->with(
                'error',
                "Không thể lưu trữ \"{$name}\": sản phẩm đang nằm trong {$openOrders} đơn chưa thanh toán. "
                .'Hãy thanh toán hoặc hủy các đơn đó trước.'
            );
        }

        $variantCount = $product->variants->whereNull('deleted_at')->count();
        $recipeCount = (int) DB::table('product_variant_recipes')
            ->whereIn('product_variant_id', $variantIds)
            ->count();
        $ordersCount = $refs['orders'][$product->id] ?? 0;

        $stamp = now();

        DB::transaction(function () use ($product, $stamp) {
            DB::table('product_variants')
                ->where('product_id', $product->id)
                ->whereNull('deleted_at')
                ->update(['deleted_at' => $stamp, 'updated_at' => $stamp]);

            DB::table('products')
                ->where('id', $product->id)
                ->update(['deleted_at' => $stamp, 'updated_at' => $stamp]);
        });

        $product->refresh();

        ActivityLogger::log('product.archive', "Lưu trữ sản phẩm {$name}", [
            'subject' => $product,
            'meta' => [
                'variants' => $variantCount,
                'recipes' => $recipeCount,
                'orders' => $ordersCount,
            ],
        ]);

        return redirect()
            ->route('admin.products.index')
            ->with(
                'status',
                "Đã lưu trữ sản phẩm \"{$name}\" ({$variantCount} biến thể). "
                ."Dữ liệu của {$ordersCount} đơn hàng cũ vẫn được giữ nguyên; "
                .'khôi phục bằng bộ lọc "Đã lưu trữ".'
            );
    }

    /** Khôi phục sản phẩm đã lưu trữ cùng các biến thể bị lưu trữ cùng lúc. */
    public function restore(int $product): RedirectResponse
    {
        /** @var Product $record */
        $record = Product::withTrashed()->findOrFail($product);

        if (! $record->trashed()) {
            return back()->with('status', "Sản phẩm \"{$record->name}\" đang hoạt động, không cần khôi phục.");
        }

        $stamp = $record->deleted_at;

        DB::transaction(function () use ($record, $stamp) {
            // Chỉ khôi phục các biến thể bị lưu trữ cùng thời điểm với sản
            // phẩm; biến thể người dùng đã bỏ trước đó vẫn là đã xóa.
            DB::table('product_variants')
                ->where('product_id', $record->id)
                ->where('deleted_at', $stamp)
                ->update(['deleted_at' => null, 'updated_at' => now()]);

            $record->restore();
        });

        ActivityLogger::log('product.restore', "Khôi phục sản phẩm {$record->name}", [
            'subject' => $record,
            'meta' => ['code' => $record->code],
        ]);

        return redirect()
            ->route('admin.products.index', ['state' => 'archived'])
            ->with('status', "Đã khôi phục sản phẩm \"{$record->name}\".");
    }

    /**
     * Dữ liệu cho form tạo/sửa (Blade + Alpine).
     *
     * @param  array<int, array<string, mixed>>  $variantRows
     */
    private function formView(Product $product, array $variantRows): View
    {
        return view('product::form', [
            'product' => $product,
            'categories' => ProductCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'variantRows' => $variantRows,
            'ingredients' => $this->ingredientPayload(),
            'modifierGroups' => $this->modifierGroupPayload($product),
            'selectedModifierIds' => $product->exists
                ? $product->modifierGroups()->pluck('modifier_groups.id')->map(fn ($id) => (int) $id)->all()
                : [],
            'typeOptions' => Product::TYPES,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function ingredientPayload(): array
    {
        return Ingredient::query()
            ->with(['group:id,name', 'baseUnit:id,name,symbol,type', 'conversions.unit'])
            ->orderBy('name')
            ->get()
            ->map(function (Ingredient $ingredient) {
                $units = [];

                if ($ingredient->baseUnit) {
                    $units[$ingredient->unit_id] = [
                        'id' => (int) $ingredient->unit_id,
                        'name' => $ingredient->baseUnit->name,
                        'symbol' => $ingredient->baseUnit->symbol,
                        'factor' => 1.0,
                        'is_base' => true,
                    ];
                }

                foreach ($ingredient->conversions as $conversion) {
                    if (! $conversion->unit || isset($units[$conversion->unit_id])) {
                        continue;
                    }

                    $units[$conversion->unit_id] = [
                        'id' => (int) $conversion->unit_id,
                        'name' => $conversion->unit->name,
                        'symbol' => $conversion->unit->symbol,
                        'factor' => (float) $conversion->conversion_factor,
                        'is_base' => (int) $conversion->unit_id === (int) $ingredient->unit_id,
                    ];
                }

                return [
                    'id' => (int) $ingredient->id,
                    'code' => $ingredient->code,
                    'name' => $ingredient->name,
                    'group' => $ingredient->group?->name,
                    'active' => (bool) $ingredient->is_active,
                    'unit_id' => (int) $ingredient->unit_id,
                    'unit_symbol' => (string) ($ingredient->baseUnit?->symbol ?? ''),
                    'price' => (float) $ingredient->reference_price,
                    'units' => array_values($units),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function modifierGroupPayload(Product $product): array
    {
        $assignedIds = $product->exists
            ? $product->modifierGroups()->pluck('modifier_groups.id')->all()
            : [];

        return ModifierGroup::query()
            ->withCount('modifiers')
            ->where(function ($query) use ($assignedIds) {
                $query->where('is_active', true);

                if ($assignedIds !== []) {
                    $query->orWhereIn('id', $assignedIds);
                }
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ModifierGroup $group) => [
                'id' => (int) $group->id,
                'name' => $group->name,
                'type_label' => $group->type_label,
                'rule_label' => $group->rule_label,
                'modifiers_count' => (int) $group->modifiers_count,
                'active' => (bool) $group->is_active,
            ])
            ->values()
            ->all();
    }

    /**
     * Lưu ảnh mới (nếu có) và trả về đường dẫn tương đối.
     *
     * @param  array<int, array<string, mixed>>  $variantRows
     * @return array{product?: string, variants?: array<int, string>}
     */
    private function uploadFiles(Request $request, array $variantRows): array
    {
        $uploads = [];

        if ($request->hasFile('image')) {
            $uploads['product'] = ImageStore::store($request->file('image'), ImageStore::KIND_PRODUCT);
        }

        foreach ($variantRows as $index => $row) {
            $file = $request->file("variants.{$index}.image");

            if ($file) {
                $uploads['variants'][$index] = ImageStore::store($file, ImageStore::KIND_VARIANT);
            }
        }

        return $uploads;
    }

    /**
     * Đồng bộ biến thể: cập nhật dòng cũ, thêm dòng mới, xóa dòng bị bỏ.
     * Công thức của mỗi biến thể được dựng lại theo dữ liệu gửi lên.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $newImages
     * @param  \Illuminate\Support\Collection<int, Ingredient>  $ingredients
     * @param  array<int, string>  $toDelete
     */
    private function syncVariants(Product $product, array $rows, array $newImages, $ingredients, array &$toDelete): void
    {
        // Gồm cả biến thể đã lưu trữ để có thể khôi phục thay vì tạo trùng tên
        // (unique product_id + name vẫn giữ nguyên hàng đã xóa mềm).
        $existing = $product->variants()->withTrashed()->get()->keyBy('id');

        foreach ($rows as $index => $row) {
            $id = (int) ($row['id'] ?? 0);
            /** @var ProductVariant $variant */
            $variant = $id > 0 && $existing->has($id) ? $existing->get($id) : null;

            if (! $variant) {
                $variant = $product->variants()->withTrashed()
                    ->where('name', $row['name'])
                    ->whereNotNull('deleted_at')
                    ->first();
            }

            if (! $variant) {
                $variant = new ProductVariant(['product_id' => $product->id]);
            } else {
                $existing->forget($variant->id);

                if ($variant->trashed()) {
                    $variant->restore();
                }
            }

            $image = $variant->image;

            if (! empty($newImages[$index])) {
                if ($image && $image !== $newImages[$index]) {
                    $toDelete[] = $image;
                }

                $image = $newImages[$index];
            } elseif (! empty($row['remove_image'])) {
                if ($image) {
                    $toDelete[] = $image;
                }

                $image = null;
            }

            $variant->fill([
                'name' => $row['name'],
                'price' => $row['price'],
                'image' => $image,
                'recipe_note' => ($row['recipe_note'] ?? '') !== '' ? $row['recipe_note'] : null,
                'sort_order' => $index + 1,
                'is_active' => (bool) $row['is_active'],
            ]);
            $variant->product_id = $product->id;
            $variant->save();

            $this->syncRecipes($product, $variant, (array) ($row['recipes'] ?? []), $ingredients);
        }

        // Biến thể bị bỏ khỏi form → lưu trữ mềm (giữ liên kết lịch sử đơn hàng).
        foreach ($existing as $removed) {
            if ($removed->trashed()) {
                continue;
            }

            $removed->delete();
        }
    }

    /**
     * Đếm số đơn hàng (và số đơn chưa thanh toán) đang tham chiếu sản phẩm.
     *
     * @param  array<int, int>  $productIds
     * @return array{orders: array<int, int>, open: array<int, int>}
     */
    private function orderReferenceCounts(array $productIds): array
    {
        if ($productIds === []) {
            return ['orders' => [], 'open' => []];
        }

        $orders = DB::table('order_items')
            ->selectRaw('product_id, COUNT(DISTINCT order_id) AS aggregate')
            ->whereIn('product_id', $productIds)
            ->groupBy('product_id')
            ->pluck('aggregate', 'product_id')
            ->map(fn ($value) => (int) $value)
            ->all();

        $open = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->selectRaw('order_items.product_id, COUNT(DISTINCT order_items.order_id) AS aggregate')
            ->whereIn('order_items.product_id', $productIds)
            ->whereIn('orders.status', Order::OPEN_STATUSES)
            ->groupBy('order_items.product_id')
            ->pluck('aggregate', 'order_items.product_id')
            ->map(fn ($value) => (int) $value)
            ->all();

        return ['orders' => $orders, 'open' => $open];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  \Illuminate\Support\Collection<int, Ingredient>  $ingredients
     */
    private function syncRecipes(Product $product, ProductVariant $variant, array $rows, $ingredients): void
    {
        $variant->recipes()->delete();

        if (! $product->isRecipe()) {
            return;
        }

        foreach ($rows as $row) {
            $ingredient = $ingredients->get((int) $row['ingredient_id']);

            if (! $ingredient) {
                continue;
            }

            $factor = 1.0;

            if ((int) $row['unit_id'] !== (int) $ingredient->unit_id) {
                $conversion = $ingredient->conversions->firstWhere('unit_id', (int) $row['unit_id']);
                $factor = $conversion && (float) $conversion->conversion_factor > 0
                    ? (float) $conversion->conversion_factor
                    : 1.0;
            }

            $quantity = (float) $row['quantity'];

            ProductVariantRecipe::create([
                'product_variant_id' => $variant->id,
                'ingredient_id' => (int) $row['ingredient_id'],
                'unit_id' => (int) $row['unit_id'],
                'quantity' => number_format($quantity, 4, '.', ''),
                'base_quantity' => number_format($quantity * $factor, 4, '.', ''),
            ]);
        }
    }

    /**
     * @param  array<int, int|string>  $groupIds
     */
    private function syncModifiers(Product $product, array $groupIds): void
    {
        $pivot = [];

        foreach (array_values($groupIds) as $index => $groupId) {
            $pivot[(int) $groupId] = ['sort_order' => $index + 1];
        }

        $product->modifierGroups()->sync($pivot);
    }
}
