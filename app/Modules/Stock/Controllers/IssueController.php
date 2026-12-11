<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;
use App\Modules\Stock\Models\StockIssue;
use App\Modules\Stock\Models\Warehouse;
use App\Modules\Stock\Requests\StockIssueRequest;
use App\Modules\Stock\Support\StockIssueCsvImporter;
use App\Modules\Stock\Support\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IssueController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'reason' => (string) $request->query('reason', ''),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];

        $query = StockIssue::query()
            ->with(['warehouse', 'creator'])
            ->withCount('items')
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('code', 'like', $like)->orWhere('note', 'like', $like);
                });
            })
            ->when($filters['reason'] !== '', fn ($query) => $query->where('reason', $filters['reason']))
            ->when($filters['from'] !== '', fn ($query) => $query->whereDate('issue_date', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->whereDate('issue_date', '<=', $filters['to']))
            ->orderByDesc('issue_date')
            ->orderByDesc('id');

        return view('stock::issues.index', [
            'issues' => $query->paginate(self::PER_PAGE)->withQueryString(),
            'reasons' => StockIssue::REASONS,
            'filters' => $filters,
            'stats' => [
                'month_count' => StockIssue::query()->whereMonth('issue_date', now()->month)
                    ->whereYear('issue_date', now()->year)->count(),
                'month_amount' => (float) StockIssue::query()->whereMonth('issue_date', now()->month)
                    ->whereYear('issue_date', now()->year)->sum('total_amount'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('stock::issues.form', $this->formData());
    }

    /** Trang nhập phiếu xuất kho từ CSV (kèm tải file mẫu). */
    public function importForm(): View
    {
        return view('stock::issues.import', [
            'result' => session('import_result'),
            'maxRows' => StockIssueCsvImporter::MAX_ROWS,
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'reasons' => StockIssue::REASONS,
            'defaultWarehouse' => Warehouse::default(),
        ]);
    }

    /** Tải file CSV mẫu (UTF-8 BOM, dấu ";" để mở đúng trong Excel tiếng Việt). */
    public function importTemplate(): StreamedResponse
    {
        $ingredient = Ingredient::query()
            ->where('is_active', true)
            ->where('stock_quantity', '>', 0)
            ->with(['baseUnit', 'conversions.unit'])
            ->orderBy('name')
            ->first();

        $rows = [];

        if ($ingredient) {
            $rows[] = [
                $ingredient->code,
                $ingredient->name,
                'Nguyên liệu',
                $ingredient->unitSymbol,
                '1',
                '',
            ];
        }

        $product = Product::query()
            ->where('type', Product::TYPE_DIRECT)
            ->where('is_active', true)
            ->where('stock_quantity', '>', 0)
            ->orderBy('name')
            ->first();

        if ($product) {
            $rows[] = [$product->code, $product->name, 'Sản phẩm', '', '1', ''];
        }

        if ($rows === []) {
            $rows[] = ['NL001', 'Đường trắng', 'Nguyên liệu', 'kg', '1', 'Hết hạn'];
        }

        $headers = StockIssueCsvImporter::TEMPLATE_HEADERS;

        return response()->streamDownload(function () use ($headers, $rows) {
            echo "\xEF\xBB\xBF";

            $out = fopen('php://output', 'w');
            fputcsv($out, array_map('csv_cell', $headers), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map('csv_cell', $row), ';', '"', '');
            }

            fclose($out);
        }, 'mau-import-phieu-xuat-kho.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function importStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:2048'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'reason' => ['required', 'string', Rule::in(array_keys(StockIssue::REASONS))],
            'issue_date' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'file.required' => 'Vui lòng chọn file CSV cần nhập.',
            'file.file' => 'File tải lên không hợp lệ.',
            'file.extensions' => 'Chỉ chấp nhận file .csv hoặc .txt.',
            'file.max' => 'File CSV tối đa 2 MB.',
            'warehouse_id.required' => 'Vui lòng chọn kho xuất.',
            'warehouse_id.exists' => 'Kho không tồn tại.',
            'reason.required' => 'Vui lòng chọn lý do xuất.',
            'reason.in' => 'Lý do xuất không hợp lệ.',
            'issue_date.required' => 'Vui lòng chọn ngày xuất.',
            'issue_date.before_or_equal' => 'Ngày xuất không được ở tương lai.',
        ]);

        $importer = new StockIssueCsvImporter();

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
            'issue_code' => null,
        ];

        // Phiếu xuất là chứng từ bất biến: còn dòng lỗi thì không lập phiếu
        // (khác nhập danh mục nguyên liệu, nơi dòng hợp lệ vẫn được lưu).
        if ($parsed['lines'] === [] || $parsed['skipped'] > 0) {
            $message = $parsed['lines'] === []
                ? 'Chưa có dòng hợp lệ nào trong file. Hãy sửa các dòng lỗi rồi tải lên lại.'
                : "Phiếu chưa được lập: còn {$parsed['skipped']} dòng lỗi. Hãy sửa các dòng dưới rồi tải lên lại.";

            return redirect()
                ->route('admin.stock.issues.import')
                ->with('import_result', $result)
                ->with('error', $message);
        }

        $data = [
            'warehouse_id' => (int) $validated['warehouse_id'],
            'reason' => $validated['reason'],
            'issue_date' => $validated['issue_date'],
            'note' => $validated['note'] ?? null,
            'created_by' => $request->user()?->id,
            'lines' => $parsed['lines'],
        ];

        try {
            $issue = StockService::issue($data);
        } catch (ValidationException $e) {
            $messageBag = $e->validator->errors();
            $first = $messageBag->first() ?: 'Không lập được phiếu xuất từ file CSV.';

            return redirect()
                ->route('admin.stock.issues.import')
                ->with('import_result', $result)
                ->with('error', 'Phiếu chưa được lập: '.$first);
        }

        ActivityLogger::log(
            'stock.issue.import',
            'Nhập CSV phiếu xuất kho '.$issue->code.': '.$issue->items->count().' dòng, lý do '
                .$issue->reason_label,
            [
                'subject' => $issue,
                'amount' => (float) $issue->total_amount,
                'meta' => [
                    'code' => $issue->code,
                    'items' => $issue->items->count(),
                    'reason' => $issue->reason_label,
                    'file' => $validated['file']->getClientOriginalName(),
                ],
            ],
        );

        $result['created'] = 1;
        $result['issue_code'] = $issue->code;

        return redirect()
            ->route('admin.stock.issues.import')
            ->with('import_result', $result)
            ->with('status', "Đã lập phiếu xuất kho {$issue->code} từ CSV: {$issue->items->count()} dòng.");
    }

    public function store(StockIssueRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['created_by'] = $request->user()?->id;

        $issue = StockService::issue($data);

        ActivityLogger::log(
            'stock.issue',
            'Xuất kho phiếu '.$issue->code.': '.$issue->items->count().' dòng, lý do '
                .$issue->reason_label,
            [
                'subject' => $issue,
                'amount' => (float) $issue->total_amount,
                'meta' => [
                    'code' => $issue->code,
                    'items' => $issue->items->count(),
                    'reason' => $issue->reason_label,
                ],
            ],
        );

        return redirect()
            ->route('admin.stock.issues.show', $issue)
            ->with('success', 'Đã lập phiếu xuất kho '.$issue->code.'.');
    }

    public function show(StockIssue $issue): View
    {
        $issue->load(['items.ingredient.baseUnit', 'items.product', 'warehouse', 'creator']);

        return view('stock::issues.show', ['issue' => $issue]);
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
            'reasons' => StockIssue::REASONS,
            'ingredients' => $ingredients,
            'products' => $products,
            'ingredientPayload' => $ingredientPayload,
            'productPayload' => $productPayload,
            'defaultWarehouse' => Warehouse::default(),
            'initialLines' => old('lines', []),
        ];
    }
}
