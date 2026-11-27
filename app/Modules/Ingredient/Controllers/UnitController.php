<?php

namespace App\Modules\Ingredient\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Ingredient\Models\IngredientUnit;
use App\Modules\Ingredient\Models\Unit;
use App\Modules\Ingredient\Requests\UnitRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Danh mục đơn vị tính dùng chung (g, kg, ml, l, hộp, bao...).
 *
 * Đơn vị đã gắn với nguyên liệu hoặc quy đổi sẽ không xóa được — chỉ có thể
 * để nguyên và không dùng nữa.
 */
class UnitController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'type' => (string) $request->query('type', ''),
            'sort' => (string) $request->query('sort', 'type'),
        ];

        $query = Unit::query()
            ->withCount(['ingredients', 'ingredientUnits'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)->orWhere('symbol', 'like', $like);
                });
            })
            ->when(array_key_exists($filters['type'], Unit::TYPES), fn ($query) => $query->where('type', $filters['type']));

        $query = match ($filters['sort']) {
            'name' => $query->orderBy('name'),
            'usage' => $query->orderByDesc('ingredients_count')->orderByDesc('ingredient_units_count'),
            'newest' => $query->orderByDesc('id'),
            default => $query->orderBy('type')->orderBy('name'),
        };

        return view('ingredient::units.index', [
            'units' => $query->get(),
            'filters' => $filters,
            'types' => Unit::TYPES,
            'stats' => [
                'total' => Unit::query()->count(),
                'types' => Unit::query()->distinct()->count('type'),
                'unused' => Unit::query()->doesntHave('ingredients')->doesntHave('ingredientUnits')->count(),
                'links' => IngredientUnit::query()->count(),
            ],
        ]);
    }

    public function create(): View
    {
        $unit = new Unit(['name' => '', 'symbol' => '', 'type' => Unit::TYPE_WEIGHT]);

        return view('ingredient::units.form', ['unit' => $unit, 'types' => Unit::TYPES]);
    }

    public function store(UnitRequest $request): RedirectResponse
    {
        $unit = Unit::create($request->validated());

        ActivityLogger::log('ingredient.unit_create', "Tạo đơn vị tính {$unit->display_name}", [
            'subject' => $unit,
            'meta' => ['unit' => $unit->symbol],
        ]);

        return redirect()
            ->route('admin.ingredients.units.index')
            ->with('status', "Đã tạo đơn vị \"{$unit->display_name}\".");
    }

    public function edit(Unit $unit): View
    {
        $unit->loadCount(['ingredients', 'ingredientUnits']);

        return view('ingredient::units.form', ['unit' => $unit, 'types' => Unit::TYPES]);
    }

    public function update(UnitRequest $request, Unit $unit): RedirectResponse
    {
        $unit->update($request->validated());

        ActivityLogger::log('ingredient.unit_update', "Cập nhật đơn vị tính {$unit->display_name}", [
            'subject' => $unit,
            'meta' => ['unit' => $unit->symbol],
        ]);

        return redirect()
            ->route('admin.ingredients.units.index')
            ->with('status', "Đã lưu thay đổi cho đơn vị \"{$unit->display_name}\".");
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        $asBase = $unit->ingredients()->count();
        $asConversion = $unit->ingredientUnits()->count();
        $inRecipes = DB::table('product_variant_recipes')->where('unit_id', $unit->id)->count();

        if ($asBase + $asConversion + $inRecipes > 0) {
            $parts = [];

            if ($asBase > 0) {
                $parts[] = $asBase.' nguyên liệu dùng làm đơn vị cơ sở';
            }
            if ($asConversion > 0) {
                $parts[] = $asConversion.' dòng quy đổi';
            }
            if ($inRecipes > 0) {
                $parts[] = $inRecipes.' công thức món';
            }

            return back()->with(
                'error',
                "Không thể xóa đơn vị \"{$unit->display_name}\": đang được dùng ở "
                .implode(', ', $parts).'.'
            );
        }

        $name = $unit->display_name;
        $unit->delete();

        ActivityLogger::log('ingredient.unit_destroy', "Xóa đơn vị tính {$name}");

        return redirect()
            ->route('admin.ingredients.units.index')
            ->with('status', "Đã xóa đơn vị \"{$name}\".");
    }
}
