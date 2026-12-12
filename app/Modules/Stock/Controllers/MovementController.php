<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;
use App\Modules\Stock\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MovementController extends Controller
{
    private const PER_PAGE = 25;

    /** Max rows streamed to CSV so a wide-open filter cannot exhaust memory/time. */
    private const EXPORT_LIMIT = 20000;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $query = $this->buildQuery($filters);

        $today = StockMovement::query()->whereDate('created_at', today());

        return view('stock::movements.index', [
            'movements' => $query->paginate(self::PER_PAGE)->withQueryString(),
            'sources' => StockMovement::SOURCES,
            'filters' => $filters,
            'stats' => [
                'today_count' => (clone $today)->count(),
                'today_in' => (float) (clone $today)->where('direction', StockMovement::DIRECTION_IN)->sum('quantity'),
                'today_out' => (float) (clone $today)->where('direction', StockMovement::DIRECTION_OUT)->sum('quantity'),
            ],
            'highlight' => $filters['item_id'] > 0 ? $this->itemLabel($filters['item_type'], $filters['item_id']) : null,
        ]);
    }

    /** CSV export of the current filter (UTF-8 BOM + ";" for Vietnamese Excel). */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);

        $query = $this->buildQuery($filters)->limit(self::EXPORT_LIMIT);

        $filename = 'bien-dong-kho-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Thời điểm', 'Loại hàng', 'Mã hàng', 'Tên hàng', 'Nguồn', 'Mã chứng từ',
                'Chiều', 'Số lượng thay đổi', 'Đơn vị', 'Số dư sau', 'Đơn giá vốn (VNĐ)',
                'Giá vốn (VNĐ)', 'Ghi chú', 'Người thao tác',
            ], ';');

            foreach ($query->cursor() as $movement) {
                fputcsv($out, [
                    $movement->created_at?->format('d/m/Y H:i:s'),
                    csv_cell($movement->item_type === StockMovement::TYPE_PRODUCT ? 'Sản phẩm' : 'Nguyên liệu'),
                    csv_cell($movement->item_code),
                    csv_cell($movement->item_name),
                    csv_cell($movement->source_label),
                    csv_cell($movement->source_code),
                    csv_cell($movement->direction_label),
                    round($movement->signed_quantity, 4),
                    csv_cell($movement->unit_label),
                    round((float) $movement->balance_after, 4),
                    (float) $movement->unit_cost,
                    (float) $movement->amount,
                    csv_cell($movement->note),
                    csv_cell($movement->creator?->name ?? 'Hệ thống'),
                ], ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Resolve filters from the query string.
     *
     * @return array{q: string, item_type: string, source: string, direction: string, item_id: int, from: string, to: string}
     */
    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'item_type' => (string) $request->query('item_type', ''),
            'source' => (string) $request->query('source', ''),
            'direction' => (string) $request->query('direction', ''),
            'item_id' => (int) $request->query('item_id', 0),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];
    }

    /** @param  array{q: string, item_type: string, source: string, direction: string, item_id: int, from: string, to: string}  $filters */
    private function buildQuery(array $filters): Builder
    {
        return StockMovement::query()
            ->with(['ingredient', 'product', 'creator'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('source_code', 'like', $like)
                        ->orWhere('note', 'like', $like)
                        ->orWhereHas('ingredient', fn ($ingredient) => $ingredient
                            ->where('name', 'like', $like)->orWhere('code', 'like', $like))
                        ->orWhereHas('product', fn ($product) => $product
                            ->where('name', 'like', $like)->orWhere('code', 'like', $like));
                });
            })
            ->when($filters['item_type'] !== '', fn ($query) => $query->where('item_type', $filters['item_type']))
            ->when($filters['source'] !== '', fn ($query) => $query->where('source', $filters['source']))
            ->when($filters['direction'] !== '', fn ($query) => $query->where('direction', $filters['direction']))
            ->when($filters['item_id'] > 0, function ($query) use ($filters) {
                $query->where(function ($inner) use ($filters) {
                    $inner->where('ingredient_id', $filters['item_id'])
                        ->orWhere('product_id', $filters['item_id']);
                });
            })
            ->when($filters['from'] !== '', fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->orderByDesc('id');
    }

    private function itemLabel(string $type, int $id): ?string
    {
        if ($type === StockMovement::TYPE_PRODUCT) {
            return Product::query()->withTrashed()->whereKey($id)->value('name');
        }

        return Ingredient::query()->whereKey($id)->value('name');
    }
}
