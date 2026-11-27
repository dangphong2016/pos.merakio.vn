<?php

namespace App\Modules\Ingredient\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Ingredient\Models\IngredientGroup;
use App\Modules\Ingredient\Models\IngredientUnit;
use App\Modules\Ingredient\Models\Unit;
use App\Modules\Ingredient\Requests\IngredientRequest;
use App\Modules\Stock\Models\StockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Quản lý nguyên liệu pha chế (ingredients) kèm bảng quy đổi đơn vị
 * (ingredient_units). Chỉ tài khoản role=admin được truy cập.
 */
class IngredientController extends Controller
{
    private const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'group' => (int) $request->query('group', 0),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'name'),
        ];

        $query = Ingredient::query()
            ->with(['group', 'baseUnit', 'conversions.unit'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)->orWhere('code', 'like', $like);
                });
            })
            ->when($filters['group'] > 0, fn ($query) => $query->where('ingredient_group_id', $filters['group']))
            ->when($filters['state'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['state'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($filters['state'] === 'out', fn ($query) => $query->where('stock_quantity', '<=', 0));

        $query = match ($filters['sort']) {
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'stock' => $query->orderByDesc('stock_quantity'),
            'price' => $query->orderByDesc('reference_price'),
            'code' => $query->orderBy('code'),
            default => $query->orderBy('name'),
        };

        $ingredients = $query->paginate(self::PER_PAGE)->withQueryString();

        $stats = [
            'total' => Ingredient::query()->count(),
            'active' => Ingredient::query()->where('is_active', true)->count(),
            'groups' => IngredientGroup::query()->count(),
            'value' => (float) Ingredient::query()
                ->selectRaw('COALESCE(SUM(stock_quantity * reference_price), 0) as total')
                ->value('total'),
        ];

        return view('ingredient::ingredients.index', [
            'ingredients' => $ingredients,
            'groups' => IngredientGroup::query()->orderBy('sort_order')->orderBy('name')->get(),
            'filters' => $filters,
            'stats' => $stats,
        ]);
    }

    public function create(): View
    {
        $ingredient = new Ingredient([
            'code' => '',
            'name' => '',
            'ingredient_group_id' => (int) (IngredientGroup::query()->orderBy('sort_order')->value('id') ?? 0),
            'unit_id' => (int) (Unit::query()->where('type', Unit::TYPE_WEIGHT)->orderBy('id')->value('id') ?? 0),
            'reference_price' => 0,
            'stock_quantity' => 0,
            'note' => '',
            'is_active' => true,
        ]);

        return view('ingredient::ingredients.form', [
            'ingredient' => $ingredient,
            'groups' => IngredientGroup::query()->orderBy('sort_order')->orderBy('name')->get(),
            'units' => Unit::query()->orderBy('type')->orderBy('name')->get(),
            'rows' => [],
        ]);
    }

    public function store(IngredientRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $ingredient = DB::transaction(function () use ($data) {
            $ingredient = Ingredient::create([
                'code' => $data['code'],
                'name' => $data['name'],
                'ingredient_group_id' => $data['ingredient_group_id'],
                'unit_id' => $data['unit_id'],
                'reference_price' => $data['reference_price'],
                'stock_quantity' => $data['stock_quantity'],
                'note' => $data['note'] ?: null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $this->syncConversions($ingredient, $data['conversions']);

            return $ingredient;
        });

        ActivityLogger::log('ingredient.create', "Tạo nguyên liệu {$ingredient->name}", [
            'subject' => $ingredient,
            'meta' => [
                'code' => $ingredient->code,
                'unit' => $ingredient->baseUnit?->symbol,
                'price' => $ingredient->reference_price,
                'units' => count($data['conversions']),
            ],
        ]);

        return redirect()
            ->route('admin.ingredients.index')
            ->with('status', "Đã tạo nguyên liệu \"{$ingredient->name}\".");
    }

    public function edit(Ingredient $ingredient): View
    {
        $ingredient->load(['baseUnit', 'conversions.unit']);

        $rows = $ingredient->conversions
            ->sortBy([
                fn (IngredientUnit $a, IngredientUnit $b) => ($a->unit_id === $ingredient->unit_id ? 0 : 1) <=> ($b->unit_id === $ingredient->unit_id ? 0 : 1),
                fn (IngredientUnit $a, IngredientUnit $b) => (int) $b->is_default <=> (int) $a->is_default,
            ])
            ->map(fn (IngredientUnit $row) => [
                'id' => $row->id,
                'unit_id' => $row->unit_id,
                'conversion_factor' => (float) $row->conversion_factor,
                'is_default' => (bool) $row->is_default,
            ])
            ->values()
            ->all();

        return view('ingredient::ingredients.form', [
            'ingredient' => $ingredient,
            'groups' => IngredientGroup::query()->orderBy('sort_order')->orderBy('name')->get(),
            'units' => Unit::query()->orderBy('type')->orderBy('name')->get(),
            'rows' => $rows,
        ]);
    }

    public function update(IngredientRequest $request, Ingredient $ingredient): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($ingredient, $data) {
            // Tồn kho chỉ thay đổi qua phiếu nhập/xuất kho, không sửa trực tiếp ở đây.
            $ingredient->update([
                'code' => $data['code'],
                'name' => $data['name'],
                'ingredient_group_id' => $data['ingredient_group_id'],
                'unit_id' => $data['unit_id'],
                'reference_price' => $data['reference_price'],
                'note' => $data['note'] ?: null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $this->syncConversions($ingredient, $data['conversions']);
        });

        ActivityLogger::log('ingredient.update', "Cập nhật nguyên liệu {$ingredient->name}", [
            'subject' => $ingredient,
            'meta' => [
                'code' => $ingredient->code,
                'unit' => $ingredient->baseUnit?->symbol,
                'price' => $ingredient->reference_price,
                'units' => count($data['conversions']),
            ],
        ]);

        return redirect()
            ->route('admin.ingredients.index')
            ->with('status', "Đã lưu thay đổi cho nguyên liệu \"{$ingredient->name}\".");
    }

    public function status(Request $request, Ingredient $ingredient): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $ingredient->update(['is_active' => (bool) $validated['is_active']]);

        ActivityLogger::log('ingredient.status', ($ingredient->is_active ? 'Bật' : 'Tạm ẩn')." nguyên liệu {$ingredient->name}", [
            'subject' => $ingredient,
            'meta' => ['status' => $ingredient->is_active ? 'Đang dùng' : 'Tạm ẩn'],
        ]);

        return back()->with(
            'status',
            ($ingredient->is_active ? 'Đã bật' : 'Đã tạm ẩn')." nguyên liệu \"{$ingredient->name}\"."
        );
    }

    public function destroy(Ingredient $ingredient): RedirectResponse
    {
        $usage = $this->usageCounts($ingredient);

        if ($usage['total'] > 0) {
            return back()->with('error', $this->usageMessage($ingredient, $usage));
        }

        if ((float) $ingredient->stock_quantity !== 0.0) {
            return back()->with(
                'error',
                "Không thể xóa \"{$ingredient->name}\": nguyên liệu còn tồn kho "
                .$ingredient->stock_label.'. Hãy xuất kho hết trước khi xóa hoặc tạm ẩn nguyên liệu.'
            );
        }

        if (StockMovement::query()
            ->where('item_type', StockMovement::TYPE_INGREDIENT)
            ->where('ingredient_id', $ingredient->id)
            ->exists()) {
            return back()->with(
                'error',
                "Không thể xóa \"{$ingredient->name}\": đã có lịch sử nhập/xuất kho. "
                .'Hãy tạm ẩn nguyên liệu để giữ nhật ký kho.'
            );
        }

        $name = $ingredient->name;
        $unitCount = $ingredient->conversions()->count();

        DB::transaction(fn () => $ingredient->delete());

        ActivityLogger::log('ingredient.destroy', "Xóa nguyên liệu {$name}", [
            'meta' => ['units' => $unitCount],
        ]);

        return redirect()
            ->route('admin.ingredients.index')
            ->with('status', "Đã xóa nguyên liệu \"{$name}\" và {$unitCount} dòng quy đổi đơn vị.");
    }

    /**
     * Đồng bộ bảng quy đổi: cập nhật dòng cũ, thêm dòng mới, xóa dòng bị bỏ.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function syncConversions(Ingredient $ingredient, array $rows): void
    {
        $keep = [];

        foreach ($rows as $row) {
            $conversion = IngredientUnit::query()->updateOrCreate(
                [
                    'ingredient_id' => $ingredient->id,
                    'unit_id' => (int) $row['unit_id'],
                ],
                [
                    'conversion_factor' => $row['conversion_factor'],
                    'is_default' => (bool) $row['is_default'],
                ]
            );

            $keep[] = $conversion->id;
        }

        IngredientUnit::query()
            ->where('ingredient_id', $ingredient->id)
            ->whereNotIn('id', $keep)
            ->delete();
    }

    /**
     * @return array{recipes: int, stocks: int, receipts: int, issues: int, logs: int, total: int}
     */
    private function usageCounts(Ingredient $ingredient): array
    {
        $counts = [
            'recipes' => DB::table('product_variant_recipes')->where('ingredient_id', $ingredient->id)->count(),
            'stocks' => DB::table('stocks')->where('ingredient_id', $ingredient->id)->count(),
            'receipts' => DB::table('stock_receipt_items')->where('ingredient_id', $ingredient->id)->count(),
            'issues' => DB::table('stock_issue_items')->where('ingredient_id', $ingredient->id)->count(),
            'logs' => DB::table('stock_logs')->where('ingredient_id', $ingredient->id)->count(),
        ];

        $counts['total'] = array_sum($counts);

        return $counts;
    }

    /**
     * @param  array{recipes: int, stocks: int, receipts: int, issues: int, logs: int, total: int}  $usage
     */
    private function usageMessage(Ingredient $ingredient, array $usage): string
    {
        $parts = [];

        if ($usage['recipes'] > 0) {
            $parts[] = $usage['recipes'].' công thức món';
        }
        if ($usage['stocks'] > 0) {
            $parts[] = $usage['stocks'].' dòng tồn kho';
        }
        if ($usage['receipts'] > 0) {
            $parts[] = $usage['receipts'].' phiếu nhập';
        }
        if ($usage['issues'] > 0) {
            $parts[] = $usage['issues'].' phiếu xuất';
        }
        if ($usage['logs'] > 0) {
            $parts[] = $usage['logs'].' lần biến động kho';
        }

        return "Không thể xóa \"{$ingredient->name}\": nguyên liệu đang được dùng ở "
            .implode(', ', $parts).'. Hãy tạm ẩn nguyên liệu thay vì xóa để giữ lịch sử kho.';
    }
}
