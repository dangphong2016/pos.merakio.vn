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
use App\Modules\Stock\Support\StockLinePayload;
use App\Modules\Stock\Support\StockService;
use Illuminate\Database\Eloquent\Builder;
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

    /** Max dòng hàng xuất ra CSV so a wide-open filter cannot exhaust memory/time. */
    private const EXPORT_LIMIT = 20000;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $query = $this->buildQuery($filters);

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

    /**
     * CSV export của danh sách phiếu xuất theo bộ lọc hiện tại
     * (UTF-8 BOM + ";" cho Excel tiếng Việt). Mỗi dòng hàng của phiếu là
     * một dòng CSV, kèm thông tin phiếu (mã, ngày, kho, lý do, người lập).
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

        $filename = 'phieu-xuat-kho-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map('csv_cell', [
                'Mã phiếu', 'Ngày xuất', 'Kho', 'Lý do', 'Ghi chú phiếu',
                'Mã hàng', 'Tên hàng', 'Loại', 'Đơn vị xuất', 'Số lượng xuất',
                'SL quy đổi', 'Đơn vị cơ sở', 'Đơn giá vốn (theo đơn vị xuất) (VNĐ)',
                'Thành tiền (VNĐ)', 'Ghi chú dòng', 'Người lập',
            ]), ';');

            $rows = 0;

            foreach ($query->cursor() as $issue) {
                foreach ($issue->items as $item) {
                    if (++$rows > self::EXPORT_LIMIT) {
                        break 2;
                    }

                    $isIngredient = $item->item_type === \App\Modules\Stock\Models\StockIssueItem::TYPE_INGREDIENT;
                    $baseUnit = $isIngredient
                        ? ($item->ingredient?->unitSymbol ?? '')
                        : 'phần';
                    $exportUnit = trim((string) ($item->unit_name ?? ''))
                        ?: ($isIngredient ? ($item->ingredient?->unitSymbol ?? '') : '');

                    fputcsv($out, [
                        csv_cell($issue->code),
                        $issue->issue_date?->format('d/m/Y'),
                        csv_cell($issue->warehouse?->name),
                        csv_cell($issue->reason_label),
                        csv_cell($issue->note),
                        csv_cell($isIngredient ? $item->ingredient?->code : $item->product?->code),
                        csv_cell($item->item_name),
                        csv_cell($isIngredient ? 'Nguyên liệu' : 'Sản phẩm'),
                        csv_cell($exportUnit),
                        round((float) $item->quantity, 4),
                        round((float) $item->base_quantity, 4),
                        csv_cell($baseUnit),
                        round((float) $item->input_unit_cost, 2),
                        round((float) $item->line_total, 2),
                        csv_cell($item->note),
                        csv_cell($issue->creator?->name),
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
     * @return array{q: string, reason: string, from: string, to: string}
     */
    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'reason' => (string) $request->query('reason', ''),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];
    }

    /** @param  array{q: string, reason: string, from: string, to: string}  $filters */
    private function buildQuery(array $filters): Builder
    {
        return StockIssue::query()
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

    /**
     * Dữ liệu cho form lập phiếu xuất: kho, lý do xuất và payload hàng hóa
     * (nguyên liệu kèm đơn vị quy đổi, sản phẩm bán trực tiếp).
     *
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'reasons' => StockIssue::REASONS,
            'ingredientPayload' => StockLinePayload::ingredients(),
            'productPayload' => StockLinePayload::products(),
            'defaultWarehouse' => Warehouse::default(),
            'initialLines' => old('lines', []),
        ];
    }
}
