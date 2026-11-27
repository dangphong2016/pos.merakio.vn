<?php

namespace App\Modules\Stock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;
use App\Modules\Stock\Models\StockIssue;
use App\Modules\Stock\Models\Warehouse;
use App\Modules\Stock\Requests\StockIssueRequest;
use App\Modules\Stock\Support\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IssueController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'reason' => (string) $request->query('reason', ''),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];

        $query = StockIssue::query()
            ->with(['warehouse', 'creator'])
            ->withCount('items')
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('code', 'like', $like)->orWhere('note', 'like', $like);
                });
            })
            ->when($filters['reason'] !== '', fn ($query) => $query->where('reason', $filters['reason']))
            ->when($filters['from'] !== '', fn ($query) => $query->whereDate('issue_date', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->whereDate('issue_date', '<=', $filters['to']))
            ->orderByDesc('issue_date')
            ->orderByDesc('id');

        return view('stock::issues.index', [
            'issues' => $query->paginate(self::PER_PAGE)->withQueryString(),
            'reasons' => StockIssue::REASONS,
            'filters' => $filters,
            'stats' => [
                'month_count' => StockIssue::query()->whereMonth('issue_date', now()->month)
                    ->whereYear('issue_date', now()->year)->count(),
                'month_amount' => (float) StockIssue::query()->whereMonth('issue_date', now()->month)
                    ->whereYear('issue_date', now()->year)->sum('total_amount'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('stock::issues.form', $this->formData());
    }

    public function store(StockIssueRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['created_by'] = $request->user()?->id;

        $issue = StockService::issue($data);

        ActivityLogger::log(
            'stock.issue',
            'Xuất kho phiếu '.$issue->code.': '.$issue->items->count().' dòng, lý do '
                .$issue->reason_label,
            [
                'subject' => $issue,
                'amount' => (float) $issue->total_amount,
                'meta' => [
                    'code' => $issue->code,
                    'items' => $issue->items->count(),
                    'reason' => $issue->reason_label,
                ],
            ],
        );

        return redirect()
            ->route('admin.stock.issues.show', $issue)
            ->with('success', 'Đã lập phiếu xuất kho '.$issue->code.'.');
    }

    public function show(StockIssue $issue): View
    {
        $issue->load(['items.ingredient.baseUnit', 'items.product', 'warehouse', 'creator']);

        return view('stock::issues.show', ['issue' => $issue]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        $ingredients = Ingredient::query()
            ->with(['group', 'baseUnit', 'conversions.unit'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $products = Product::query()
            ->where('type', Product::TYPE_DIRECT)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $ingredientPayload = $ingredients->map(function (Ingredient $ingredient) {
            $units = $ingredient->conversions
                ->map(fn ($conversion) => [
                    'id' => (int) $conversion->unit_id,
                    'symbol' => (string) ($conversion->unit?->symbol ?? ''),
                    'factor' => (float) $conversion->conversion_factor,
                    'is_base' => (int) $conversion->unit_id === (int) $ingredient->unit_id,
                ])
                ->values()
                ->all();

            if (! collect($units)->contains(fn ($unit) => $unit['is_base'])) {
                array_unshift($units, [
                    'id' => (int) $ingredient->unit_id,
                    'symbol' => $ingredient->unitSymbol,
                    'factor' => 1.0,
                    'is_base' => true,
                ]);
            }

            return [
                'id' => (int) $ingredient->id,
                'code' => $ingredient->code,
                'name' => $ingredient->name,
                'group' => $ingredient->group?->name ?? '',
                'base_unit' => $ingredient->unitSymbol,
                'units' => $units,
                'stock' => (float) $ingredient->stock_quantity,
            ];
        })->values()->all();

        $productPayload = $products->map(fn (Product $product) => [
            'id' => (int) $product->id,
            'code' => $product->code,
            'name' => $product->name,
            'stock' => (float) $product->stock_quantity,
        ])->values()->all();

        return [
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'reasons' => StockIssue::REASONS,
            'ingredients' => $ingredients,
            'products' => $products,
            'ingredientPayload' => $ingredientPayload,
            'productPayload' => $productPayload,
            'defaultWarehouse' => Warehouse::default(),
            'initialLines' => old('lines', []),
        ];
    }
}
