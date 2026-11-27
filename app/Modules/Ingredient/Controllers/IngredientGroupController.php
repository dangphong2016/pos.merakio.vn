<?php

namespace App\Modules\Ingredient\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Ingredient\Models\IngredientGroup;
use App\Modules\Ingredient\Requests\IngredientGroupRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Quản lý nhóm nguyên liệu (Trà, Sữa, Đường, Topping...). */
class IngredientGroupController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'priority'),
        ];

        $query = IngredientGroup::query()
            ->withCount('ingredients')
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)
                        ->orWhere('description', 'like', $like);
                });
            })
            ->when($filters['state'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['state'] === 'inactive', fn ($query) => $query->where('is_active', false));

        $query = match ($filters['sort']) {
            'name' => $query->orderBy('name'),
            'items' => $query->orderByDesc('ingredients_count')->orderBy('name'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderBy('sort_order')->orderBy('name'),
        };

        return view('ingredient::groups.index', [
            'groups' => $query->get(),
            'filters' => $filters,
            'stats' => [
                'total' => IngredientGroup::query()->count(),
                'active' => IngredientGroup::query()->where('is_active', true)->count(),
                'empty' => IngredientGroup::query()->doesntHave('ingredients')->count(),
                'ingredients' => Ingredient::query()->count(),
            ],
        ]);
    }

    public function create(): View
    {
        $group = new IngredientGroup([
            'code' => '',
            'name' => '',
            'description' => '',
            'sort_order' => (int) IngredientGroup::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);

        return view('ingredient::groups.form', ['group' => $group]);
    }

    public function store(IngredientGroupRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $group = IngredientGroup::create($data);

        ActivityLogger::log('ingredient.group_create', "Tạo nhóm nguyên liệu {$group->name}", [
            'subject' => $group,
            'meta' => ['code' => $group->code],
        ]);

        return redirect()
            ->route('admin.ingredients.groups.index')
            ->with('status', "Đã tạo nhóm nguyên liệu \"{$group->name}\".");
    }

    public function edit(IngredientGroup $group): View
    {
        $group->loadCount('ingredients');

        return view('ingredient::groups.form', ['group' => $group]);
    }

    public function update(IngredientGroupRequest $request, IngredientGroup $group): RedirectResponse
    {
        $group->update($request->validated());

        ActivityLogger::log('ingredient.group_update', "Cập nhật nhóm nguyên liệu {$group->name}", [
            'subject' => $group,
            'meta' => ['code' => $group->code],
        ]);

        return redirect()
            ->route('admin.ingredients.groups.index')
            ->with('status', "Đã lưu thay đổi cho nhóm \"{$group->name}\".");
    }

    public function status(Request $request, IngredientGroup $group): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $group->update(['is_active' => (bool) $validated['is_active']]);

        ActivityLogger::log('ingredient.group_status', ($group->is_active ? 'Bật' : 'Tạm ẩn')." nhóm nguyên liệu {$group->name}", [
            'subject' => $group,
        ]);

        return back()->with(
            'status',
            ($group->is_active ? 'Đã bật' : 'Đã tạm ẩn')." nhóm \"{$group->name}\"."
        );
    }

    public function destroy(IngredientGroup $group): RedirectResponse
    {
        $count = $group->ingredients()->count();

        if ($count > 0) {
            return back()->with(
                'error',
                "Không thể xóa \"{$group->name}\": nhóm đang chứa {$count} nguyên liệu. "
                .'Hãy chuyển nguyên liệu sang nhóm khác hoặc tạm ẩn nhóm.'
            );
        }

        $name = $group->name;
        $group->delete();

        ActivityLogger::log('ingredient.group_destroy', "Xóa nhóm nguyên liệu {$name}");

        return redirect()
            ->route('admin.ingredients.groups.index')
            ->with('status', "Đã xóa nhóm \"{$name}\".");
    }
}
