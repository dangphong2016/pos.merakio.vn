<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;
use App\Modules\Stock\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MovementController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'item_type' => (string) $request->query('item_type', ''),
            'source' => (string) $request->query('source', ''),
            'direction' => (string) $request->query('direction', ''),
            'item_id' => (int) $request->query('item_id', 0),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];

        $query = StockMovement::query()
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

    private function itemLabel(string $type, int $id): ?string
    {
        if ($type === StockMovement::TYPE_PRODUCT) {
            return Product::query()->withTrashed()->whereKey($id)->value('name');
        }

        return Ingredient::query()->whereKey($id)->value('name');
    }
}
