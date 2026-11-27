<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Stock\Models\StockReceipt;
use App\Modules\Stock\Models\Supplier;
use App\Modules\Stock\Requests\SupplierRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Danh mục nhà cung cấp: nguồn chọn cho phiếu nhập kho.
 * Chỉ tài khoản admin được quản lý (middleware admin.only).
 */
class SupplierController extends Controller
{
    private const PER_PAGE = 20;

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

    public function create(): View
    {
        $supplier = new Supplier([
            'code' => '',
            'name' => '',
            'is_active' => true,
        ]);

        return view('stock::suppliers.form', ['supplier' => $supplier]);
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
