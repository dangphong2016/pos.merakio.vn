<?php

namespace App\Modules\Dining\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Dining\Requests\TableRequest;
use App\Modules\Order\Models\DiningArea;
use App\Modules\Order\Models\DiningTable;
use App\Modules\Order\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TableController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'area' => (int) $request->query('area', 0),
            'status' => (string) $request->query('status', ''),
            'active' => (string) $request->query('active', ''),
        ];

        $query = DiningTable::query()
            ->with(['area:id,name,code,status', 'openOrder:id,code,dining_table_id,status,total'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', $like)
                    ->orWhere('table_code', 'like', $like));
            })
            ->when($filters['area'] > 0, fn ($query) => $query->where('area_id', $filters['area']))
            ->when(in_array($filters['status'], DiningTable::MANUAL_STATUSES, true),
                fn ($query) => $query->where('status', $filters['status']))
            ->when(in_array($filters['active'], ['1', '0'], true),
                fn ($query) => $query->where('is_active', $filters['active'] === '1'))
            ->orderBy('area_id')
            ->orderBy('sort_order')
            ->orderBy('table_code');

        $tables = $query->paginate(self::PER_PAGE)->withQueryString();

        $areas = DiningArea::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'code', 'status']);

        $stats = [
            'total' => DiningTable::query()->count(),
            'active' => DiningTable::query()->where('is_active', true)->count(),
            'capacity' => (int) DiningTable::query()->sum('capacity'),
            'occupied' => Order::query()->open()->whereNotNull('dining_table_id')->distinct()->count('dining_table_id'),
        ];

        return view('dining::tables.index', [
            'tables' => $tables,
            'areas' => $areas,
            'filters' => $filters,
            'stats' => $stats,
        ]);
    }

    public function create(Request $request): View
    {
        $areaId = (int) $request->query('area', 0);

        $area = $areaId > 0
            ? DiningArea::query()->find($areaId)
            : DiningArea::query()->orderBy('sort_order')->first();

        return view('dining::tables.form', [
            'table' => new DiningTable([
                'area_id' => $area?->id,
                'table_code' => $this->suggestCode(),
                'name' => '',
                'capacity' => 4,
                'status' => DiningTable::STATUS_AVAILABLE,
                'is_active' => true,
                'sort_order' => $area
                    ? (int) DiningTable::query()->where('area_id', $area->id)->max('sort_order') + 1
                    : 1,
                'notes' => null,
            ]),
            'areas' => DiningArea::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'code', 'status']),
        ]);
    }

    public function store(TableRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $table = DiningTable::create($data);

        ActivityLogger::log('table.create', "Tạo bàn {$table->name} ({$table->table_code})", [
            'table' => $table,
            'meta' => [
                'area' => $table->area?->name,
                'capacity' => $table->capacity,
            ],
        ]);

        return redirect()
            ->route('admin.dining.tables.index')
            ->with('status', "Đã tạo bàn \"{$table->name}\". Mã QR đã sẵn sàng để in.");
    }

    public function edit(DiningTable $table): View
    {
        $table->load(['area:id,name,code', 'openOrder:id,code,dining_table_id,status']);

        return view('dining::tables.form', [
            'table' => $table,
            'areas' => DiningArea::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'code', 'status']),
        ]);
    }

    public function update(TableRequest $request, DiningTable $table): RedirectResponse
    {
        $data = $request->validated();

        $openOrder = Order::query()->where('dining_table_id', $table->id)->open()->latest('id')->first();

        if ($openOrder) {
            if (! $data['is_active']) {
                return back()->withInput()->withErrors([
                    'is_active' => "Bàn đang có đơn {$openOrder->code}, không thể tạm ẩn. Hãy thanh toán hoặc hủy đơn trước.",
                ]);
            }

            // Trạng thái thật của bàn đang phục vụ do đơn quyết định.
            $data['status'] = DiningTable::STATUS_OCCUPIED;
        }

        $table->update($data);

        ActivityLogger::log('table.update', "Cập nhật bàn {$table->name} ({$table->table_code})", [
            'table' => $table,
            'meta' => [
                'area' => $table->area?->name,
                'capacity' => $table->capacity,
                'status' => $table->status_label,
            ],
        ]);

        return redirect()
            ->route('admin.dining.tables.index')
            ->with('status', "Đã lưu thay đổi cho bàn \"{$table->name}\".");
    }

    public function status(Request $request, DiningTable $table): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:available,reserved'],
        ]);

        $openOrder = Order::query()->where('dining_table_id', $table->id)->open()->latest('id')->first();

        if ($openOrder) {
            return back()->withErrors([
                'status' => "Bàn {$table->name} đang có đơn {$openOrder->code}. Chỉ có thể đổi trạng thái sau khi đơn kết thúc.",
            ]);
        }

        $table->update(['status' => $validated['status']]);

        ActivityLogger::log(
            'table.status',
            "Bàn {$table->name}: {$table->status_label}",
            ['table' => $table, 'meta' => ['status' => $table->status_label]],
        );

        return back()->with('status', "Bàn \"{$table->name}\" → {$table->status_label}.");
    }

    public function active(Request $request, DiningTable $table): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $openOrder = Order::query()->where('dining_table_id', $table->id)->open()->latest('id')->first();

        if (! $validated['is_active'] && $openOrder) {
            return back()->withErrors([
                'is_active' => "Bàn {$table->name} đang có đơn {$openOrder->code}, không thể tạm ẩn.",
            ]);
        }

        $table->update(['is_active' => (bool) $validated['is_active']]);

        ActivityLogger::log(
            'table.toggle',
            ($table->is_active ? 'Bật' : 'Tạm ẩn')." bàn {$table->name}",
            ['table' => $table, 'meta' => ['status' => $table->is_active ? 'Đang dùng' : 'Tạm ẩn']],
        );

        return back()->with(
            'status',
            ($table->is_active ? 'Đã bật' : 'Đã tạm ẩn')." bàn \"{$table->name}\".",
        );
    }

    public function destroy(DiningTable $table): RedirectResponse
    {
        $orderCount = Order::query()->where('dining_table_id', $table->id)->count();

        if ($orderCount > 0) {
            return back()->withErrors([
                'table' => "Không thể xóa bàn \"{$table->name}\": bàn đã có {$orderCount} đơn trong lịch sử. Hãy tạm ẩn bàn thay vì xóa để giữ báo cáo.",
            ]);
        }

        $name = $table->name;
        $table->delete();

        ActivityLogger::log('table.destroy', "Xóa bàn {$name}", ['meta' => ['table' => $name]]);

        return redirect()
            ->route('admin.dining.tables.index')
            ->with('status', "Đã xóa bàn \"{$name}\".");
    }

    /** Gợi ý mã bàn kế tiếp: B01, B02… (bỏ qua mã đã dùng). */
    private function suggestCode(): string
    {
        $next = (int) DiningTable::query()->count() + 1;

        do {
            $code = 'B'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
            $next++;
        } while (DiningTable::query()->where('table_code', $code)->exists());

        return $code;
    }
}
