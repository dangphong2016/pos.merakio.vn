<?php

namespace App\Modules\Dining\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Order\Models\DiningArea;
use App\Modules\Order\Models\DiningTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Trang in mã QR gọi món. Mỗi bàn một thẻ QR trỏ tới menu công khai
 * (/menu/{qr_token}); bấm “Tạo lại mã” sẽ thu hồi mọi bản in cũ của bàn đó.
 */
class QrController extends Controller
{
    public function index(Request $request): View
    {
        $areaId = (int) $request->query('area', 0);

        $areas = DiningArea::query()
            ->with(['tables' => fn ($query) => $query
                ->orderBy('sort_order')
                ->orderBy('table_code')
                ->where('is_active', true)])
            ->when($areaId > 0, fn ($query) => $query->whereKey($areaId))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $tables = $areas->flatMap->tables;

        if ($request->boolean('print') && $tables->isNotEmpty()) {
            ActivityLogger::log(
                'table.qr_print',
                'In '.$tables->count().' mã QR gọi món'.($areaId > 0 ? ' cho '.$areas->first()?->name : ''),
                ['meta' => ['items' => $tables->count(), 'area' => $areas->first()?->name]],
            );
        }

        return view('dining::qr', [
            'areas' => $areas,
            'areaId' => $areaId,
            'autoPrint' => $request->boolean('print'),
            'allAreas' => DiningArea::query()->orderBy('sort_order')->get(['id', 'name', 'code']),
            'restaurant' => config('app.name'),
        ]);
    }

    public function regenerate(DiningTable $table): RedirectResponse
    {
        $table->regenerateQrToken();

        ActivityLogger::log(
            'table.qr_regenerate',
            "Tạo lại mã QR cho bàn {$table->name}",
            ['table' => $table],
        );

        return redirect()
            ->route('admin.dining.qr', ['area' => $table->area_id])
            ->with('status', "Đã tạo mã QR mới cho bàn \"{$table->name}\". Mã QR đã in trước đó không còn hiệu lực — hãy in lại.");
    }
}
