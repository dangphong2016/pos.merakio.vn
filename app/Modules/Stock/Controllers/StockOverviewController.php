<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Stock\Support\StockAlertService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    /**
     * Xuất CSV tồn kho nhanh theo bộ lọc đang xem (UTF-8 BOM + ";" cho Excel tiếng Việt).
     *
     * Dùng đúng StockAlertService::overview() như trang index nên file khớp filter
     * q/state trên màn hình: nguyên liệu trước, sản phẩm bán trực tiếp sau, cùng thứ tự tên.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
        ];

        if (! in_array($filters['state'], ['', 'low', 'out'], true)) {
            $filters['state'] = '';
        }

        $overview = StockAlertService::overview($filters['q'], $filters['state']);
        $labels = ['out' => 'Hết hàng', 'low' => 'Sắp hết', 'ok' => 'Đủ hàng'];

        $filename = 'ton-kho-nhanh-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($overview, $labels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map('csv_cell', [
                'Loại', 'Mã', 'Tên', 'Đơn vị tính', 'Tồn thực', 'Đang giữ', 'Khả dụng', 'Ngưỡng', 'Tình trạng',
            ]), ';');

            $rows = [
                ['Nguyên liệu', $overview['ingredients']],
                ['Sản phẩm bán trực tiếp', $overview['products']],
            ];

            foreach ($rows as [$typeLabel, $items]) {
                foreach ($items as $row) {
                    fputcsv($out, [
                        csv_cell($typeLabel),
                        csv_cell($row['code']),
                        csv_cell($row['name']),
                        csv_cell($row['unit']),
                        round((float) $row['stock'], 4),
                        round((float) $row['reserved'], 4),
                        round((float) $row['available'], 4),
                        round((float) $row['threshold'], 4),
                        csv_cell($labels[$row['state']] ?? $row['state']),
                    ], ';');
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
