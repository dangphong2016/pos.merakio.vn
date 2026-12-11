<?php

namespace App\Modules\Warehouse\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Stock\Models\Warehouse;
use App\Modules\Warehouse\Requests\WarehouseRequest;
use App\Modules\Warehouse\Support\WarehouseCsvImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Danh mục kho (warehouses) — nơi chứa nguyên liệu/sản phẩm.
 *
 * Chỉ tài khoản role=admin được truy cập (middleware admin.only ở route).
 * Kho đã có phiếu nhập/xuất/biến động kho không xóa được — chỉ tạm ẩn.
 * Model dùng chung `Stock\Models\Warehouse` để phiếu kho luôn cùng ánh xạ.
 */
class WarehouseController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'name'),
        ];

        $query = Warehouse::query()
            ->withCount([
                'receipts',
                'issues',
                'movements',
            ])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('address', 'like', $like);
                });
            })
            ->when($filters['state'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['state'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($filters['state'] === 'used', fn ($query) => $query->has('receipts', '>', 0)->orHas('issues', '>', 0)->orHas('movements', '>', 0));

        $query = match ($filters['sort']) {
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'code' => $query->orderBy('code'),
            'usage' => $query->orderByDesc('receipts_count')->orderByDesc('issues_count')->orderByDesc('movements_count'),
            default => $query->orderBy('name'),
        };

        $warehouses = $query->get();

        $stats = [
            'total' => Warehouse::query()->count(),
            'active' => Warehouse::query()->where('is_active', true)->count(),
            'inactive' => Warehouse::query()->where('is_active', false)->count(),
            'used' => Warehouse::query()
                ->has('receipts', '>', 0)
                ->orHas('issues', '>', 0)
                ->orHas('movements', '>', 0)
                ->count(),
        ];

        return view('warehouse::warehouses.index', [
            'warehouses' => $warehouses,
            'filters' => $filters,
            'stats' => $stats,
        ]);
    }

    /** Trang nhập kho từ CSV (kèm tải file mẫu). */
    public function importForm(): View
    {
        return view('warehouse::warehouses.import', [
            'result' => session('import_result'),
            'maxRows' => WarehouseCsvImporter::MAX_ROWS,
        ]);
    }

    /** Tải file CSV mẫu (UTF-8 BOM, dấu ";" để mở đúng trong Excel tiếng Việt). */
    public function importTemplate(): StreamedResponse
    {
        $rows = [
            ['KHO_CN2', 'Kho chi nhánh 2', 'Số 456 Lê Lợi, Quận 1, TP.HCM', 'Kho bán lẻ khu vực trung tâm', 'Đang dùng'],
            ['', 'Kho phụ liệu', 'Khu công nghiệp Tân Tạo, Bình Tân, TP.HCM', '', 'Đang dùng'],
            ['KHO_TAM', 'Kho tạm hàng lỗi', '', 'Chờ xử lý hàng hư hỏng', 'Tạm ẩn'],
        ];

        $headers = WarehouseCsvImporter::TEMPLATE_HEADERS;

        return response()->streamDownload(function () use ($headers, $rows) {
            echo "\xEF\xBB\xBF";

            $out = fopen('php://output', 'w');
            fputcsv($out, array_map('csv_cell', $headers), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map('csv_cell', $row), ';', '"', '');
            }

            fclose($out);
        }, 'mau-import-kho.csv', [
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

        $importer = new WarehouseCsvImporter(updateExisting: $request->boolean('update_existing'));

        try {
            $result = $importer->import($validated['file']);
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['file' => $e->getMessage()])
                ->withInput();
        }

        if ($result['created'] + $result['updated'] > 0) {
            ActivityLogger::log(
                'warehouse.import',
                "Nhập CSV kho: {$result['created']} mới, {$result['updated']} cập nhật",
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

        $message = "Đã nhập CSV: thêm mới {$result['created']} kho";
        if ($result['updated'] > 0) {
            $message .= ", cập nhật {$result['updated']}";
        }
        if ($result['skipped'] > 0) {
            $message .= ", bỏ qua {$result['skipped']} dòng lỗi";
        }

        return redirect()
            ->route('admin.warehouses.import')
            ->with('import_result', $result)
            ->with($result['skipped'] > 0 ? 'error' : 'status', $message.'.');
    }

    public function create(): View
    {
        $warehouse = new Warehouse([
            'code' => '',
            'name' => '',
            'address' => '',
            'note' => '',
            'is_active' => true,
        ]);

        return view('warehouse::warehouses.form', ['warehouse' => $warehouse]);
    }

    public function store(WarehouseRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $warehouse = Warehouse::create([
            'code' => $data['code'],
            'name' => $data['name'],
            'address' => ($data['address'] ?? '') ?: null,
            'note' => ($data['note'] ?? '') ?: null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        ActivityLogger::log('warehouse.create', "Tạo kho {$warehouse->name}", [
            'subject' => $warehouse,
            'meta' => ['code' => $warehouse->code],
        ]);

        return redirect()
            ->route('admin.warehouses.index')
            ->with('status', "Đã tạo kho \"{$warehouse->name}\".");
    }

    public function edit(Warehouse $warehouse): View
    {
        $warehouse->loadCount(['receipts', 'issues', 'movements']);

        return view('warehouse::warehouses.form', ['warehouse' => $warehouse]);
    }

    public function update(WarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $data = $request->validated();

        $warehouse->update([
            'code' => $data['code'],
            'name' => $data['name'],
            'address' => ($data['address'] ?? '') ?: null,
            'note' => ($data['note'] ?? '') ?: null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        ActivityLogger::log('warehouse.update', "Cập nhật kho {$warehouse->name}", [
            'subject' => $warehouse,
            'meta' => ['code' => $warehouse->code],
        ]);

        return redirect()
            ->route('admin.warehouses.index')
            ->with('status', "Đã lưu thay đổi cho kho \"{$warehouse->name}\".");
    }

    public function status(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $warehouse->update(['is_active' => (bool) $validated['is_active']]);

        ActivityLogger::log('warehouse.status', ($warehouse->is_active ? 'Bật' : 'Tạm ẩn')." kho {$warehouse->name}", [
            'subject' => $warehouse,
            'meta' => ['status' => $warehouse->is_active ? 'Đang dùng' : 'Tạm ẩn'],
        ]);

        return back()->with(
            'status',
            ($warehouse->is_active ? 'Đã bật' : 'Đã tạm ẩn')." kho \"{$warehouse->name}\"."
        );
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        $receipts = $warehouse->receipts()->count();
        $issues = $warehouse->issues()->count();
        $movements = $warehouse->movements()->count();

        if ($receipts + $issues + $movements > 0) {
            $parts = [];

            if ($receipts > 0) {
                $parts[] = $receipts.' phiếu nhập';
            }
            if ($issues > 0) {
                $parts[] = $issues.' phiếu xuất';
            }
            if ($movements > 0) {
                $parts[] = $movements.' dòng biến động kho';
            }

            return back()->with(
                'error',
                "Không thể xóa kho \"{$warehouse->name}\": đang được dùng ở "
                .implode(', ', $parts).'. Hãy tạm ẩn kho thay vì xóa để giữ lịch sử kho.'
            );
        }

        $name = $warehouse->name;
        $warehouse->delete();

        ActivityLogger::log('warehouse.destroy', "Xóa kho {$name}");

        return redirect()
            ->route('admin.warehouses.index')
            ->with('status', "Đã xóa kho \"{$name}\".");
    }
}
