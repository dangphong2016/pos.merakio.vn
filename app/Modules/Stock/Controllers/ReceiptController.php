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
use App\Modules\Stock\Support\StockLinePayload;
use App\Modules\Stock\Support\StockReceiptCsvImporter;
use App\Modules\Stock\Support\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceiptController extends Controller
{
    private const PER_PAGE = 15;

    /** Max dòng hàng xuất ra CSV so a wide-open filter cannot exhaust memory/time. */
    private const EXPORT_LIMIT = 20000;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $query = $this->buildQuery($filters);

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

    /**
     * CSV export của danh sách phiếu nhập theo bộ lọc hiện tại
     * (UTF-8 BOM + ";" cho Excel tiếng Việt). Mỗi dòng hàng của phiếu là
     * một dòng CSV, kèm thông tin phiếu (mã, ngày, kho, nhà cung cấp, người lập).
     */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->buildQuery($this->filters($request))
            ->with([
                'items' => fn ($items) => $items->orderBy('id'),
                'items.ingredient.baseUnit',
                'items.product',
            ])
            ->limit(self::EXPORT_LIMIT);

        $filename = 'phieu-nhap-kho-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map('csv_cell', [
                'Mã phiếu', 'Ngày nhập', 'Kho', 'Nhà cung cấp', 'Ghi chú phiếu',
                'Mã hàng', 'Tên hàng', 'Loại', 'Đơn vị nhập', 'Số lượng nhập',
                'SL quy đổi', 'Đơn vị cơ sở', 'Đơn giá nhập (VNĐ)',
                'Thành tiền (VNĐ)', 'Ghi chú dòng', 'Người lập',
            ]), ';');

            $rows = 0;

            foreach ($query->cursor() as $receipt) {
                foreach ($receipt->items as $item) {
                    if (++$rows > self::EXPORT_LIMIT) {
                        break 2;
                    }

                    $isIngredient = $item->item_type === \App\Modules\Stock\Models\StockReceiptItem::TYPE_INGREDIENT;
                    $baseUnit = $isIngredient
                        ? ($item->ingredient?->unitSymbol ?? '')
                        : 'phần';
                    $exportUnit = trim((string) ($item->unit_name ?? ''))
                        ?: ($isIngredient ? ($item->ingredient?->unitSymbol ?? '') : '');

                    fputcsv($out, [
                        csv_cell($receipt->code),
                        $receipt->receipt_date?->format('d/m/Y'),
                        csv_cell($receipt->warehouse?->name),
                        csv_cell($receipt->supplier_name),
                        csv_cell($receipt->note),
                        csv_cell($isIngredient ? $item->ingredient?->code : $item->product?->code),
                        csv_cell($item->item_name),
                        csv_cell($isIngredient ? 'Nguyên liệu' : 'Sản phẩm'),
                        csv_cell($exportUnit),
                        round((float) $item->quantity, 4),
                        round((float) $item->base_quantity, 4),
                        csv_cell($baseUnit),
                        round((float) $item->unit_cost, 2),
                        round((float) $item->line_total, 2),
                        csv_cell($item->note),
                        csv_cell($receipt->creator?->name),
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
     * @return array{q: string, supplier: int, from: string, to: string}
     */
    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'supplier' => (int) $request->query('supplier', 0),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];
    }

    /** @param  array{q: string, supplier: int, from: string, to: string}  $filters */
    private function buildQuery(array $filters): Builder
    {
        return StockReceipt::query()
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

    /**
     * Dữ liệu cho form lập phiếu: kho, nhà cung cấp và payload hàng hóa
     * (nguyên liệu kèm đơn vị quy đổi, sản phẩm bán trực tiếp).
     *
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'ingredientPayload' => StockLinePayload::ingredients(),
            'productPayload' => StockLinePayload::products(),
            'defaultWarehouse' => Warehouse::default(),
            'initialLines' => old('lines', []),
        ];
    }
}
