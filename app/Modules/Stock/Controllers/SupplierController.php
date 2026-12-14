<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Stock\Models\StockReceipt;
use App\Modules\Stock\Models\Supplier;
use App\Modules\Stock\Requests\SupplierRequest;
use App\Modules\Stock\Support\SupplierCsvImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Danh mục nhà cung cấp: nguồn chọn cho phiếu nhập kho.
 * Chỉ tài khoản admin được quản lý (middleware admin.only).
 */
class SupplierController extends Controller
{
    private const PER_PAGE = 20;

    /** Max rows streamed to CSV so a wide-open filter cannot exhaust memory/time. */
    private const EXPORT_LIMIT = 20000;

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
        ];

        $query = Supplier::query()
            ->withCount('receipts')
            ->withSum('receipts', 'total_amount')
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('contact_person', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when($filters['state'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['state'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name');

        return view('stock::suppliers.index', [
            'suppliers' => $query->paginate(self::PER_PAGE)->withQueryString(),
            'filters' => $filters,
            'stats' => [
                'total' => Supplier::query()->count(),
                'active' => Supplier::query()->where('is_active', true)->count(),
                'linked' => Supplier::query()->has('receipts')->count(),
                'purchase' => (float) StockReceipt::query()->whereNotNull('supplier_id')->sum('total_amount'),
            ],
        ]);
    }

    /**
     * CSV export of the current filter (UTF-8 BOM + ";" for Vietnamese Excel).
     *
     * Đúng 8 cột của SupplierCsvImporter (TEMPLATE_HEADERS) nên file xuất ra
     * nhập lại được qua trang Nhập CSV. Trạng thái dùng "Đang bật"/"Tạm ngưng"
     * đúng định dạng importer chấp nhận.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
        ];

        $query = Supplier::query()
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('contact_person', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when($filters['state'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['state'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->limit(self::EXPORT_LIMIT);

        $filename = 'nha-cung-cap-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map('csv_cell', SupplierCsvImporter::TEMPLATE_HEADERS), ';', '"', '');

            foreach ($query->cursor() as $supplier) {
                fputcsv($out, [
                    csv_cell($supplier->code),
                    csv_cell($supplier->name),
                    csv_cell($supplier->contact_person),
                    csv_cell($supplier->phone),
                    csv_cell($supplier->email),
                    csv_cell($supplier->address),
                    csv_cell($supplier->note),
                    csv_cell($supplier->is_active ? 'Đang bật' : 'Tạm ngưng'),
                ], ';', '"', '');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function create(): View
    {
        $supplier = new Supplier([
            'code' => '',
            'name' => '',
            'is_active' => true,
        ]);

        return view('stock::suppliers.form', ['supplier' => $supplier]);
    }

    /** Trang nhập nhà cung cấp từ CSV (kèm tải file mẫu). */
    public function importForm(): View
    {
        return view('stock::suppliers.import', [
            'result' => session('import_result'),
            'maxRows' => SupplierCsvImporter::MAX_ROWS,
        ]);
    }

    /** Tải file CSV mẫu (UTF-8 BOM, dấu ";" để mở đúng trong Excel tiếng Việt). */
    public function importTemplate(): StreamedResponse
    {
        $rows = [
            ['NCC001', 'Công ty Trà Việt', 'Nguyễn Văn A', '0901234567', 'kinhdoanh@traviet.vn', '12 Nguyễn Trãi, Quận 1, TP.HCM', 'Trà khô, trà túi lọc', 'Đang bật'],
            ['', 'Công ty Sữa Mộc Châu', 'Trần Thị B', '0987654321', '', '', 'Sữa đặc, sữa tươi', 'Đang bật'],
            ['', 'Bao bì Xanh', 'Lê Văn C', '0912345678', 'baobixanh@example.com', 'KCN Tân Bình, TP.HCM', 'Ly, ống hút, túi giấy', 'Tạm ngưng'],
        ];

        $headers = SupplierCsvImporter::TEMPLATE_HEADERS;

        return response()->streamDownload(function () use ($headers, $rows) {
            echo "\xEF\xBB\xBF";

            $out = fopen('php://output', 'w');
            fputcsv($out, array_map('csv_cell', $headers), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map('csv_cell', $row), ';', '"', '');
            }

            fclose($out);
        }, 'mau-import-nha-cung-cap.csv', [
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

        $importer = new SupplierCsvImporter(updateExisting: $request->boolean('update_existing'));

        try {
            $result = $importer->import($validated['file']);
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['file' => $e->getMessage()])
                ->withInput();
        }

        if ($result['created'] + $result['updated'] > 0) {
            ActivityLogger::log(
                'stock.supplier_import',
                "Nhập CSV nhà cung cấp: {$result['created']} mới, {$result['updated']} cập nhật",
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

        $message = "Đã nhập CSV: thêm mới {$result['created']} nhà cung cấp";
        if ($result['updated'] > 0) {
            $message .= ", cập nhật {$result['updated']}";
        }
        if ($result['skipped'] > 0) {
            $message .= ", bỏ qua {$result['skipped']} dòng lỗi";
        }

        return redirect()
            ->route('admin.stock.suppliers.import')
            ->with('import_result', $result)
            ->with($result['skipped'] > 0 ? 'error' : 'status', $message.'.');
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        $supplier = Supplier::create($request->validated());

        ActivityLogger::log('stock.supplier_create', "Tạo nhà cung cấp {$supplier->name}", [
            'subject' => $supplier,
            'meta' => ['code' => $supplier->code],
        ]);

        return redirect()
            ->route('admin.stock.suppliers.index')
            ->with('status', "Đã tạo nhà cung cấp \"{$supplier->name}\".");
    }

    public function edit(Supplier $supplier): View
    {
        $supplier->loadCount('receipts');

        return view('stock::suppliers.form', ['supplier' => $supplier]);
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        ActivityLogger::log('stock.supplier_update', "Cập nhật nhà cung cấp {$supplier->name}", [
            'subject' => $supplier,
            'meta' => ['code' => $supplier->code],
        ]);

        return redirect()
            ->route('admin.stock.suppliers.index')
            ->with('status', "Đã lưu thay đổi cho nhà cung cấp \"{$supplier->name}\".");
    }

    public function status(Request $request, Supplier $supplier): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $supplier->update(['is_active' => (bool) $validated['is_active']]);

        ActivityLogger::log(
            'stock.supplier_status',
            ($supplier->is_active ? 'Bật' : 'Tạm ngưng')." nhà cung cấp {$supplier->name}",
            ['subject' => $supplier],
        );

        return back()->with(
            'status',
            ($supplier->is_active ? 'Đã bật' : 'Đã tạm ngưng')." nhà cung cấp \"{$supplier->name}\"."
        );
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $count = $supplier->receipts()->count();

        if ($count > 0) {
            return back()->with(
                'error',
                "Không thể xóa \"{$supplier->name}\": nhà cung cấp đã gắn với {$count} phiếu nhập kho. "
                .'Hãy tạm ngưng nhà cung cấp thay vì xóa để giữ lịch sử kho.'
            );
        }

        $name = $supplier->name;
        $supplier->delete();

        ActivityLogger::log('stock.supplier_destroy', "Xóa nhà cung cấp {$name}");

        return redirect()
            ->route('admin.stock.suppliers.index')
            ->with('status', "Đã xóa nhà cung cấp \"{$name}\".");
    }
}
