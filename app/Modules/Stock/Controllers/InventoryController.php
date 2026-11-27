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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'name'),
        ];

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

        $ingredientQuery = Ingredient::query()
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

        $productQuery = Product::query()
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

        $ingredientQuery = match ($filters['sort']) {
            'stock_asc' => $ingredientQuery->orderBy('stock_quantity')->orderBy('name'),
            'stock_desc' => $ingredientQuery->orderByDesc('stock_quantity')->orderBy('name'),
            'value' => $ingredientQuery->orderByRaw('stock_quantity * reference_price desc'),
            default => $ingredientQuery->orderBy('name'),
        };

        $productQuery = match ($filters['sort']) {
            'stock_asc' => $productQuery->orderBy('stock_quantity')->orderBy('name'),
            'stock_desc' => $productQuery->orderByDesc('stock_quantity')->orderBy('name'),
            default => $productQuery->orderBy('name'),
        };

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
