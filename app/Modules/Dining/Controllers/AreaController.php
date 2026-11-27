<?php

namespace App\Modules\Dining\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Dining\Requests\AreaRequest;
use App\Modules\Order\Models\DiningArea;
use App\Modules\Order\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AreaController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', ''),
        ];

        $areas = DiningArea::query()
            ->withCount('tables')
            ->withCount(['tables as active_tables_count' => fn ($query) => $query->where('is_active', true)])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(fn ($inner) => $inner->where('name', 'like', $like)->orWhere('code', 'like', $like));
            })
            ->when(in_array($filters['status'], [DiningArea::STATUS_ACTIVE, DiningArea::STATUS_INACTIVE], true),
                fn ($query) => $query->where('status', $filters['status']))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $openByArea = Order::query()
            ->whereIn('orders.status', Order::OPEN_STATUSES)
            ->whereNotNull('dining_table_id')
            ->join('dining_tables', 'dining_tables.id', '=', 'orders.dining_table_id')
            ->selectRaw('dining_tables.area_id as area_id, count(*) as total')
            ->groupBy('dining_tables.area_id')
            ->pluck('total', 'area_id');

        return view('dining::areas.index', [
            'areas' => $areas,
            'filters' => $filters,
            'openByArea' => $openByArea,
        ]);
    }

    public function create(): View
    {
        return view('dining::areas.form', [
            'area' => new DiningArea([
                'name' => '',
                'code' => $this->suggestCode(),
                'sort_order' => (int) DiningArea::query()->max('sort_order') + 1,
                'status' => DiningArea::STATUS_ACTIVE,
            ]),
        ]);
    }

    public function store(AreaRequest $request): RedirectResponse
    {
        $area = DiningArea::create($request->validated());

        ActivityLogger::log('area.create', "Tạo khu vực {$area->name} ({$area->code})", [
            'subject' => $area,
            'meta' => ['status' => $area->isActive() ? 'Đang dùng' : 'Tạm ẩn'],
        ]);

        return redirect()
            ->route('admin.dining.areas.index')
            ->with('status', "Đã tạo khu vực \"{$area->name}\".");
    }

    public function edit(DiningArea $area): View
    {
        $area->loadCount('tables');

        return view('dining::areas.form', ['area' => $area]);
    }

    public function update(AreaRequest $request, DiningArea $area): RedirectResponse
    {
        $area->update($request->validated());

        ActivityLogger::log('area.update', "Cập nhật khu vực {$area->name} ({$area->code})", [
            'subject' => $area,
            'meta' => ['status' => $area->isActive() ? 'Đang dùng' : 'Tạm ẩn'],
        ]);

        return redirect()
            ->route('admin.dining.areas.index')
            ->with('status', "Đã lưu thay đổi cho khu vực \"{$area->name}\".");
    }

    public function toggle(Request $request, DiningArea $area): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);

        if ($validated['status'] === DiningArea::STATUS_INACTIVE) {
            $openOrders = Order::query()
                ->open()
                ->whereHas('table', fn ($query) => $query->where('area_id', $area->id))
                ->count();

            if ($openOrders > 0) {
                return back()->withErrors([
                    'area' => "Không thể tạm ẩn \"{$area->name}\": khu vực còn {$openOrders} đơn đang mở. Hãy thanh toán hoặc hủy các đơn đó trước.",
                ]);
            }
        }

        $area->update(['status' => $validated['status']]);

        ActivityLogger::log('area.toggle', ($area->isActive() ? 'Bật' : 'Tạm ẩn')." khu vực {$area->name}", [
            'subject' => $area,
            'meta' => ['status' => $area->isActive() ? 'Đang dùng' : 'Tạm ẩn'],
        ]);

        return back()->with(
            'status',
            ($area->isActive() ? 'Đã bật' : 'Đã tạm ẩn')." khu vực \"{$area->name}\"."
        );
    }

    public function destroy(DiningArea $area): RedirectResponse
    {
        $tableCount = $area->tables()->count();

        if ($tableCount > 0) {
            return back()->withErrors([
                'area' => "Không thể xóa \"{$area->name}\": khu vực còn {$tableCount} bàn. Hãy chuyển hoặc xóa các bàn trước.",
            ]);
        }

        $name = $area->name;
        $area->delete();

        ActivityLogger::log('area.destroy', "Xóa khu vực {$name}", ['meta' => ['area' => $name]]);

        return redirect()
            ->route('admin.dining.areas.index')
            ->with('status', "Đã xóa khu vực \"{$name}\".");
    }

    /** Gợi ý mã khu vực kế tiếp: KV001, KV002… */
    private function suggestCode(): string
    {
        $last = DiningArea::query()->orderByDesc('id')->value('code');
        $next = 1;

        if ($last && preg_match('/(\d+)$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        do {
            $code = 'KV'.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            $next++;
        } while (DiningArea::query()->where('code', $code)->exists());

        return $code;
    }
}
