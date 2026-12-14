<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Models\StockReceiptItem;
use App\Modules\Stock\Models\Warehouse;
use App\Modules\Stock\Requests\StockAdjustRequest;
use App\Modules\Stock\Requests\StockThresholdRequest;
use App\Modules\Stock\Support\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tổng quan tồn kho + điều chỉnh nhanh theo kiểm kê.
 *
 * Nguyên liệu hiển thị theo đơn vị cơ sở (ingredients.stock_quantity), sản phẩm
 * direct theo "phần" (products.stock_quantity). Mọi thay đổi đều đi qua
 * StockService để lại stock_movements.
 */
class InventoryController extends Controller
{
    private const PER_PAGE = 12;

    /** Max rows streamed to CSV so a wide-open filter cannot exhaust memory/time. */
    private const EXPORT_LIMIT = 20000;

    public function index(Request $request): View
    {
        $filters = $this->inventoryFilters($request);

        $ingredientQuery = $this->ingredientStockQuery($filters);
        $productQuery = $this->productStockQuery($filters);

        $ingredients = $ingredientQuery->paginate(self::PER_PAGE, ['*'], 'page_ig')->withQueryString();
        $products = $productQuery->paginate(self::PER_PAGE, ['*'], 'page_pr')->withQueryString();

        $ingredientValue = (float) Ingredient::query()
            ->selectRaw('COALESCE(SUM(stock_quantity * reference_price), 0) as total')
            ->value('total');

        $productCosts = $this->latestProductCosts(
            $products->getCollection()->pluck('id')->all()
        );

        // Giá trị toàn bộ sản phẩm direct (không chỉ trang hiện tại).
        $allDirect = Product::query()
            ->where('type', Product::TYPE_DIRECT)
            ->get(['id', 'stock_quantity']);
        $allCosts = $this->latestProductCosts($allDirect->pluck('id')->all());
        $productValue = 0.0;

        foreach ($allDirect as $directProduct) {
            $productValue += (float) $directProduct->stock_quantity * (float) ($allCosts[$directProduct->id] ?? 0);
        }

        $stats = [
            'ingredients' => Ingredient::query()->count(),
            'products' => Product::query()->where('type', Product::TYPE_DIRECT)->count(),
            'low' => Ingredient::query()
                ->where('low_stock_threshold', '>', 0)
                ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
                ->count()
                + Product::query()
                    ->where('type', Product::TYPE_DIRECT)
                    ->where('low_stock_threshold', '>', 0)
                    ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
                    ->count(),
            'out' => Ingredient::query()->where('stock_quantity', '<=', 0)->count()
                + Product::query()->where('type', Product::TYPE_DIRECT)->where('stock_quantity', '<=', 0)->count(),
            'value' => $ingredientValue,
            'product_value' => $productValue,
            'today_in' => (float) StockMovement::query()
                ->where('direction', StockMovement::DIRECTION_IN)
                ->whereDate('created_at', today())
                ->sum('quantity'),
            'today_out' => (float) StockMovement::query()
                ->where('direction', StockMovement::DIRECTION_OUT)
                ->whereDate('created_at', today())
                ->sum('quantity'),
        ];

        return view('stock::inventory', [
            'ingredients' => $ingredients,
            'products' => $products,
            'productCosts' => $productCosts,
            'stats' => $stats,
            'filters' => $filters,
            'warehouse' => Warehouse::default(),
        ]);
    }

    /**
     * CSV export of the current filter (UTF-8 BOM + ";" for Vietnamese Excel).
     *
     * Dùng đúng query/filter/sort như trang index nên file khớp màn hình:
     * nguyên liệu trước, sản phẩm direct sau, cùng thứ tự đang xem.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->inventoryFilters($request);

        $ingredients = $this->ingredientStockQuery($filters)->limit(self::EXPORT_LIMIT);
        $products = $this->productStockQuery($filters)->limit(self::EXPORT_LIMIT);

        $productCosts = $this->latestProductCosts(
            $products->get(['id'])->pluck('id')->all()
        );

        $stateLabel = static fn (float $stock, float $threshold): string => $stock <= 0
            ? 'Hết hàng'
            : ($threshold > 0 && $stock <= $threshold ? 'Sắp hết' : 'Đủ hàng');

        $filename = 'ton-kho-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($ingredients, $products, $productCosts, $stateLabel) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map('csv_cell', [
                'Loại', 'Mã', 'Tên', 'Nhóm/Danh mục', 'Đơn vị tính', 'Tồn kho',
                'Ngưỡng cảnh báo', 'Giá vốn/Giá tham chiếu', 'Giá trị tồn', 'Tình trạng',
            ]), ';');

            foreach ($ingredients->cursor() as $ingredient) {
                $referencePrice = (float) $ingredient->reference_price;
                $stock = (float) $ingredient->stock_quantity;

                fputcsv($out, [
                    csv_cell('Nguyên liệu'),
                    csv_cell($ingredient->code),
                    csv_cell($ingredient->name),
                    csv_cell($ingredient->group?->name),
                    csv_cell($ingredient->baseUnit?->symbol),
                    round($stock, 4),
                    round((float) $ingredient->low_stock_threshold, 4),
                    $referencePrice,
                    round($stock * $referencePrice, 2),
                    csv_cell($stateLabel($stock, (float) $ingredient->low_stock_threshold)),
                ], ';');
            }

            foreach ($products->cursor() as $product) {
                $unitCost = (float) ($productCosts[$product->id] ?? 0);
                $stock = (float) $product->stock_quantity;

                fputcsv($out, [
                    csv_cell('Sản phẩm bán trực tiếp'),
                    csv_cell($product->code),
                    csv_cell($product->name),
                    csv_cell($product->category?->name),
                    csv_cell('phần'),
                    round($stock, 4),
                    round((float) $product->low_stock_threshold, 4),
                    $unitCost,
                    round($stock * $unitCost, 2),
                    csv_cell($stateLabel($stock, (float) $product->low_stock_threshold)),
                ], ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** @return array{q: string, state: string, sort: string} */
    private function inventoryFilters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'name'),
        ];
    }

    /** @param  array{q: string, state: string, sort: string}  $filters */
    private function ingredientStockQuery(array $filters): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

        $query = Ingredient::query()
            ->with(['group', 'baseUnit', 'conversions.unit'])
            ->when($filters['q'] !== '', function ($query) use ($like) {
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)->orWhere('code', 'like', $like);
                });
            })
            ->when($filters['state'] === 'out', fn ($query) => $query->where('stock_quantity', '<=', 0))
            ->when($filters['state'] === 'low', fn ($query) => $query
                ->where('low_stock_threshold', '>', 0)
                ->whereColumn('stock_quantity', '<=', 'low_stock_threshold'));

        return match ($filters['sort']) {
            'stock_asc' => $query->orderBy('stock_quantity')->orderBy('name'),
            'stock_desc' => $query->orderByDesc('stock_quantity')->orderBy('name'),
            'value' => $query->orderByRaw('stock_quantity * reference_price desc'),
            default => $query->orderBy('name'),
        };
    }

    /** @param  array{q: string, state: string, sort: string}  $filters */
    private function productStockQuery(array $filters): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

        $query = Product::query()
            ->with('category')
            ->where('type', Product::TYPE_DIRECT)
            ->when($filters['q'] !== '', function ($query) use ($like) {
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)->orWhere('code', 'like', $like);
                });
            })
            ->when($filters['state'] === 'out', fn ($query) => $query->where('stock_quantity', '<=', 0))
            ->when($filters['state'] === 'low', fn ($query) => $query
                ->where('low_stock_threshold', '>', 0)
                ->whereColumn('stock_quantity', '<=', 'low_stock_threshold'));

        return match ($filters['sort']) {
            'stock_asc' => $query->orderBy('stock_quantity')->orderBy('name'),
            'stock_desc' => $query->orderByDesc('stock_quantity')->orderBy('name'),
            default => $query->orderBy('name'),
        };
    }

    public function adjust(StockAdjustRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $type = $data['item_type'];
        $id = (int) $data['item_id'];
        $newQuantity = (float) $data['new_quantity'];

        $current = $type === StockMovement::TYPE_INGREDIENT
            ? (float) Ingredient::query()->whereKey($id)->value('stock_quantity')
            : (float) Product::query()->whereKey($id)->value('stock_quantity');

        $delta = round($newQuantity - $current, 4);

        if (abs($delta) < 0.0001) {
            return back()->with('warning', 'Tồn kho thực tế không thay đổi, không tạo bút toán điều chỉnh.');
        }

        $movement = StockService::adjust($type, $id, $delta, trim($data['reason']));

        ActivityLogger::log(
            'stock.adjust',
            'Điều chỉnh tồn kho '.$movement->item_name.': '.($delta > 0 ? '+' : '')
                .Ingredient::formatQuantity($delta, 4).' → '.Ingredient::formatQuantity($newQuantity, 4).' '.$movement->unit_label,
            [
                'subject' => $movement,
                'meta' => [
                    'item' => $movement->item_name,
                    'quantity_before' => $current,
                    'quantity_after' => $newQuantity,
                    'quantity' => $delta,
                    'reason' => trim($data['reason']),
                ],
            ],
        );

        return back()->with('success', 'Đã điều chỉnh tồn kho '.$movement->item_name.' về '
            .Ingredient::formatQuantity($newQuantity, 4).' '.$movement->unit_label.'.');
    }

    public function threshold(StockThresholdRequest $request): RedirectResponse
    {
        $data = $request->validated();

        StockService::setThreshold($data['item_type'], (int) $data['item_id'], (float) $data['threshold']);

        return back()->with('success', 'Đã cập nhật ngưỡng cảnh báo tồn kho.');
    }

    /**
     * Giá vốn gần nhất của sản phẩm direct, lấy từ dòng phiếu nhập mới nhất.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, float>
     */
    private function latestProductCosts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $lastIds = StockReceiptItem::query()
            ->selectRaw('product_id, MAX(id) as last_id')
            ->where('item_type', StockMovement::TYPE_PRODUCT)
            ->whereIn('product_id', $productIds)
            ->groupBy('product_id')
            ->pluck('last_id', 'product_id');

        if ($lastIds->isEmpty()) {
            return [];
        }

        return StockReceiptItem::query()
            ->whereIn('id', $lastIds->values()->all())
            ->get()
            ->mapWithKeys(fn (StockReceiptItem $item) => [(int) $item->product_id => (float) $item->unit_cost])
            ->all();
    }
}
