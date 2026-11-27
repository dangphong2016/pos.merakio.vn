<?php

namespace App\Modules\Dining\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Order\Models\DiningArea;
use App\Modules\Order\Models\DiningTable;
use App\Modules\Order\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tổng quan sơ đồ bàn dành cho quản lý: mỗi khu vực một nhóm thẻ bàn kèm
 * trạng thái thật (tính theo đơn đang mở) và lối tắt quản lý / in QR.
 */
class DiningController extends Controller
{
    public function index(Request $request): View
    {
        $areaId = (int) $request->query('area', 0);

        $allAreas = DiningArea::query()
            ->with([
                'tables' => fn ($query) => $query
                    ->orderBy('sort_order')
                    ->orderBy('table_code')
                    ->with(['openOrder:id,code,dining_table_id,status,source,total,created_at']),
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $tables = $allAreas->flatMap->tables;

        $stats = [
            'areas' => $allAreas->count(),
            'areas_active' => $allAreas->where('status', DiningArea::STATUS_ACTIVE)->count(),
            'tables' => $tables->count(),
            'tables_active' => $tables->where('is_active', true)->count(),
            'capacity' => (int) $tables->sum('capacity'),
            'occupied' => $tables->filter(fn (DiningTable $table) => $table->openOrder !== null)->count(),
            'qr_ready' => $tables->filter(fn (DiningTable $table) => filled($table->qr_token))->count(),
        ];

        $qrOrdersToday = Order::query()
            ->where('source', Order::SOURCE_QR)
            ->whereDate('created_at', now()->toDateString())
            ->count();

        return view('dining::index', [
            'areas' => $areaId > 0 ? $allAreas->where('id', $areaId)->values() : $allAreas,
            'filterAreas' => $allAreas,
            'stats' => $stats,
            'qrOrdersToday' => $qrOrdersToday,
            'activeAreaFilter' => $areaId,
        ]);
    }
}
