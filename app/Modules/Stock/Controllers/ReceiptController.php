<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;
use App\Modules\Stock\Models\StockReceipt;
use App\Modules\Stock\Models\Supplier;
use App\Modules\Stock\Models\Warehouse;
use App\Modules\Stock\Requests\StockReceiptRequest;
use App\Modules\Stock\Support\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'supplier' => (int) $request->query('supplier', 0),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];

        $query = StockReceipt::query()
            ->with(['warehouse', 'supplierModel', 'creator'])
            ->withCount('items')
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('code', 'like', $like)->orWhere('supplier', 'like', $like);
                });
            })
            ->when($filters['supplier'] > 0, fn ($query) => $query->where('supplier_id', $filters['supplier']))
            ->when($filters['from'] !== '', fn ($query) => $query->whereDate('receipt_date', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->whereDate('receipt_date', '<=', $filters['to']))
            ->orderByDesc('receipt_date')
            ->orderByDesc('id');

        return view('stock::receipts.index', [
            'receipts' => $query->paginate(self::PER_PAGE)->withQueryString(),
            'suppliers' => Supplier::query()->orderBy('name')->get(),
            'filters' => $filters,
            'stats' => [
                'month_count' => StockReceipt::query()->whereMonth('receipt_date', now()->month)
                    ->whereYear('receipt_date', now()->year)->count(),
                'month_amount' => (float) StockReceipt::query()->whereMonth('receipt_date', now()->month)
                    ->whereYear('receipt_date', now()->year)->sum('total_amount'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('stock::receipts.form', $this->formData());
    }

    public function store(StockReceiptRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['created_by'] = $request->user()?->id;

        if (! empty($data['supplier_id'])) {
            // Lưu tên nhà cung cấp tại thời điểm lập phiếu để chứng từ không đổi
            // khi danh mục nhà cung cấp được sửa sau này.
            $data['supplier'] = Supplier::query()->whereKey($data['supplier_id'])->value('name');
        }

        $receipt = StockService::receive($data);

        ActivityLogger::log(
            'stock.receipt',
            'Nhập kho phiếu '.$receipt->code.': '.$receipt->items->count().' dòng, tổng '
                .vnd($receipt->total_amount),
            [
                'subject' => $receipt,
                'amount' => (float) $receipt->total_amount,
                'meta' => [
                    'code' => $receipt->code,
                    'items' => $receipt->items->count(),
                    'total' => (float) $receipt->total_amount,
                    'supplier' => $receipt->supplier_name,
                ],
            ],
        );

        return redirect()
            ->route('admin.stock.receipts.show', $receipt)
            ->with('success', 'Đã lập phiếu nhập kho '.$receipt->code.'.');
    }

    public function show(StockReceipt $receipt): View
    {
        $receipt->load(['items.ingredient.baseUnit', 'items.product', 'warehouse', 'supplierModel', 'creator']);

        return view('stock::receipts.show', ['receipt' => $receipt]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        $ingredients = Ingredient::query()
            ->with(['group', 'baseUnit', 'conversions.unit'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $products = Product::query()
            ->where('type', Product::TYPE_DIRECT)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $ingredientPayload = $ingredients->map(function (Ingredient $ingredient) {
            $units = $ingredient->conversions
                ->map(fn ($conversion) => [
                    'id' => (int) $conversion->unit_id,
                    'symbol' => (string) ($conversion->unit?->symbol ?? ''),
                    'factor' => (float) $conversion->conversion_factor,
                    'is_base' => (int) $conversion->unit_id === (int) $ingredient->unit_id,
                ])
                ->values()
                ->all();

            // Đảm bảo đơn vị cơ sở luôn có mặt, kể cả khi chưa khai báo quy đổi.
            if (! collect($units)->contains(fn ($unit) => $unit['is_base'])) {
                array_unshift($units, [
                    'id' => (int) $ingredient->unit_id,
                    'symbol' => $ingredient->unitSymbol,
                    'factor' => 1.0,
                    'is_base' => true,
                ]);
            }

            return [
                'id' => (int) $ingredient->id,
                'code' => $ingredient->code,
                'name' => $ingredient->name,
                'group' => $ingredient->group?->name ?? '',
                'base_unit' => $ingredient->unitSymbol,
                'units' => $units,
                'stock' => (float) $ingredient->stock_quantity,
            ];
        })->values()->all();

        $productPayload = $products->map(fn (Product $product) => [
            'id' => (int) $product->id,
            'code' => $product->code,
            'name' => $product->name,
            'stock' => (float) $product->stock_quantity,
        ])->values()->all();

        return [
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'ingredients' => $ingredients,
            'products' => $products,
            'ingredientPayload' => $ingredientPayload,
            'productPayload' => $productPayload,
            'defaultWarehouse' => Warehouse::default(),
            'initialLines' => old('lines', []),
        ];
    }
}
