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
use App\Modules\Stock\Support\StockReceiptCsvImporter;
use App\Modules\Stock\Support\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    /** Trang nhập phiếu nhập kho từ CSV (kèm tải file mẫu). */
    public function importForm(): View
    {
        return view('stock::receipts.import', [
            'result' => session('import_result'),
            'maxRows' => StockReceiptCsvImporter::MAX_ROWS,
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'defaultWarehouse' => Warehouse::default(),
        ]);
    }

    /** Tải file CSV mẫu (UTF-8 BOM, dấu ";" để mở đúng trong Excel tiếng Việt). */
    public function importTemplate(): StreamedResponse
    {
        $ingredient = Ingredient::query()
            ->where('is_active', true)
            ->with(['baseUnit', 'conversions.unit'])
            ->orderBy('name')
            ->first();

        $rows = [];

        if ($ingredient) {
            $conversionUnit = $ingredient->conversions
                ->first(fn ($conversion) => (int) $conversion->unit_id !== (int) $ingredient->unit_id);
            $unitSymbol = $conversionUnit?->unit?->symbol ?? $ingredient->unitSymbol;

            $rows[] = [
                $ingredient->code,
                $ingredient->name,
                'Nguyên liệu',
                $unitSymbol,
                '25',
                (string) (int) round(((float) $ingredient->reference_price) * max(1.0, (float) ($conversionUnit?->conversion_factor ?? 1))),
                '',
            ];
        }

        $product = Product::query()
            ->where('type', Product::TYPE_DIRECT)
            ->where('is_active', true)
            ->orderBy('name')
            ->first();

        if ($product) {
            $rows[] = [$product->code, $product->name, 'Sản phẩm', '', '50', '0', ''];
        }

        if ($rows === []) {
            $rows[] = ['NL001', 'Đường trắng', 'Nguyên liệu', 'kg', '25', '25000', 'Nhập đợt đầu tuần'];
        }

        $headers = StockReceiptCsvImporter::TEMPLATE_HEADERS;

        return response()->streamDownload(function () use ($headers, $rows) {
            echo "\xEF\xBB\xBF";

            $out = fopen('php://output', 'w');
            fputcsv($out, array_map('csv_cell', $headers), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map('csv_cell', $row), ';', '"', '');
            }

            fclose($out);
        }, 'mau-import-phieu-nhap-kho.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function importStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:2048'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'receipt_date' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'file.required' => 'Vui lòng chọn file CSV cần nhập.',
            'file.file' => 'File tải lên không hợp lệ.',
            'file.extensions' => 'Chỉ chấp nhận file .csv hoặc .txt.',
            'file.max' => 'File CSV tối đa 2 MB.',
            'warehouse_id.required' => 'Vui lòng chọn kho nhập.',
            'warehouse_id.exists' => 'Kho không tồn tại.',
            'supplier_id.exists' => 'Nhà cung cấp không tồn tại.',
            'receipt_date.required' => 'Vui lòng chọn ngày nhập.',
            'receipt_date.before_or_equal' => 'Ngày nhập không được ở tương lai.',
        ]);

        $importer = new StockReceiptCsvImporter();

        try {
            $parsed = $importer->parse($validated['file']);
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['file' => $e->getMessage()])
                ->withInput();
        }

        $result = [
            'created' => 0,
            'updated' => 0,
            'skipped' => $parsed['skipped'],
            'total' => $parsed['total'],
            'errors' => $parsed['errors'],
            'receipt_code' => null,
        ];

        // Phiếu nhập là chứng từ bất biến: còn dòng lỗi thì không lập phiếu
        // (khác nhập danh mục nguyên liệu, nơi dòng hợp lệ vẫn được lưu).
        if ($parsed['lines'] === [] || $parsed['skipped'] > 0) {
            $message = $parsed['lines'] === []
                ? 'Chưa có dòng hợp lệ nào trong file. Hãy sửa các dòng lỗi rồi tải lên lại.'
                : "Phiếu chưa được lập: còn {$parsed['skipped']} dòng lỗi. Hãy sửa các dòng dưới rồi tải lên lại.";

            return redirect()
                ->route('admin.stock.receipts.import')
                ->with('import_result', $result)
                ->with('error', $message);
        }

        $data = [
            'warehouse_id' => (int) $validated['warehouse_id'],
            'supplier_id' => ! empty($validated['supplier_id']) ? (int) $validated['supplier_id'] : null,
            'receipt_date' => $validated['receipt_date'],
            'note' => $validated['note'] ?? null,
            'created_by' => $request->user()?->id,
            'lines' => $parsed['lines'],
        ];

        if (! empty($data['supplier_id'])) {
            $data['supplier'] = Supplier::query()->whereKey($data['supplier_id'])->value('name');
        }

        $receipt = StockService::receive($data);

        ActivityLogger::log(
            'stock.receipt.import',
            'Nhập CSV phiếu nhập kho '.$receipt->code.': '.$receipt->items->count().' dòng, tổng '
                .vnd($receipt->total_amount),
            [
                'subject' => $receipt,
                'amount' => (float) $receipt->total_amount,
                'meta' => [
                    'code' => $receipt->code,
                    'items' => $receipt->items->count(),
                    'total' => (float) $receipt->total_amount,
                    'supplier' => $receipt->supplier_name,
                    'file' => $validated['file']->getClientOriginalName(),
                ],
            ],
        );

        $result['created'] = 1;
        $result['receipt_code'] = $receipt->code;

        return redirect()
            ->route('admin.stock.receipts.import')
            ->with('import_result', $result)
            ->with('status', "Đã lập phiếu nhập kho {$receipt->code} từ CSV: {$receipt->items->count()} dòng.");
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
