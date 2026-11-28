<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Stock\Support\StockAlertService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tồn kho nhanh (chỉ đọc) cho mọi tài khoản đã đăng nhập.
 *
 * Khác với trang quản trị `admin/stock`: không có form nhập/xuất/điều chỉnh,
 * không sửa dữ liệu. Mục đích là để thu ngân và pha chế thấy ngay còn bao nhiêu,
 * đang bị giữ bao nhiêu bởi đơn chưa thanh toán và mặt hàng nào sắp hết.
 */
class StockOverviewController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
        ];

        if (! in_array($filters['state'], ['', 'low', 'out'], true)) {
            $filters['state'] = '';
        }

        $overview = StockAlertService::overview($filters['q'], $filters['state']);

        return view('stock::overview', [
            'filters' => $filters,
            'ingredients' => $overview['ingredients'],
            'products' => $overview['products'],
            'stats' => $overview['stats'],
            'canManageStock' => (bool) auth()->user()?->isAdmin(),
        ]);
    }
}
