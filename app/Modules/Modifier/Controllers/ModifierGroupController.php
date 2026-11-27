<?php

namespace App\Modules\Modifier\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Modifier\Requests\ModifierGroupRequest;
use App\Modules\Order\Models\Modifier;
use App\Modules\Order\Models\ModifierGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Quản trị nhóm tùy chọn món (modifier_groups) và các tùy chọn con (modifiers).
 *
 * Chỉ tài khoản role=admin được truy cập (route middleware admin.only + request authorize).
 */
class ModifierGroupController extends Controller
{
    private const PER_PAGE = 12;

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'type' => (string) $request->query('type', ''),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'priority'),
        ];

        $query = ModifierGroup::query()
            ->withCount(['modifiers', 'products'])
            ->with(['modifiers' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id')])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhereHas('modifiers', fn ($modifier) => $modifier->where('name', 'like', $like));
                });
            })
            ->when(in_array($filters['type'], [ModifierGroup::TYPE_SINGLE, ModifierGroup::TYPE_MULTIPLE], true), function ($query) use ($filters) {
                $query->where('selection_type', $filters['type']);
            })
            ->when($filters['state'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['state'] === 'inactive', fn ($query) => $query->where('is_active', false));

        $query = match ($filters['sort']) {
            'name' => $query->orderBy('name'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'items' => $query->orderByDesc('modifiers_count')->orderBy('sort_order'),
            default => $query->orderBy('sort_order')->orderBy('id'),
        };

        $groups = $query->paginate(self::PER_PAGE)->withQueryString();

        $stats = [
            'groups' => ModifierGroup::query()->count(),
            'active' => ModifierGroup::query()->where('is_active', true)->count(),
            'modifiers' => Modifier::query()->count(),
            'used' => ModifierGroup::query()->has('products')->count(),
        ];

        return view('modifier::index', [
            'groups' => $groups,
            'filters' => $filters,
            'stats' => $stats,
        ]);
    }

    public function create(): View
    {
        $group = new ModifierGroup([
            'name' => '',
            'selection_type' => ModifierGroup::TYPE_SINGLE,
            'min_select' => 0,
            'max_select' => 1,
            'sort_order' => (int) ModifierGroup::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);
        $group->setRelation('modifiers', collect());

        return view('modifier::form', [
            'group' => $group,
            'items' => [[
                'id' => null,
                'name' => '',
                'price' => 0,
                'is_default' => false,
                'is_active' => true,
            ]],
        ]);
    }

    public function store(ModifierGroupRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $group = DB::transaction(function () use ($data) {
            $group = ModifierGroup::create($this->payload($data));
            $this->syncModifiers($group, $data['modifiers'] ?? []);

            return $group;
        });

        ActivityLogger::log('modifier.group_create', "Tạo nhóm tùy chọn {$group->name}", [
            'subject' => $group,
            'meta' => ['type' => $group->type_label, 'items' => count($data['modifiers'] ?? [])],
        ]);

        return redirect()
            ->route('admin.modifiers.index')
            ->with('status', "Đã tạo nhóm tùy chọn \"{$group->name}\".");
    }

    public function edit(ModifierGroup $group): View
    {
        $group->load(['modifiers' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id')]);

        $items = $group->modifiers->map(fn (Modifier $modifier) => [
            'id' => $modifier->id,
            'name' => $modifier->name,
            'price' => (float) $modifier->price,
            'is_default' => (bool) $modifier->is_default,
            'is_active' => (bool) $modifier->is_active,
        ])->values()->all();

        if ($items === []) {
            $items = [[
                'id' => null,
                'name' => '',
                'price' => 0,
                'is_default' => false,
                'is_active' => true,
            ]];
        }

        return view('modifier::form', [
            'group' => $group,
            'items' => $items,
        ]);
    }

    public function update(ModifierGroupRequest $request, ModifierGroup $group): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($group, $data) {
            $group->update($this->payload($data));
            $this->syncModifiers($group, $data['modifiers'] ?? []);
        });

        ActivityLogger::log('modifier.group_update', "Cập nhật nhóm tùy chọn {$group->name}", [
            'subject' => $group,
            'meta' => ['type' => $group->type_label, 'items' => count($data['modifiers'] ?? [])],
        ]);

        return redirect()
            ->route('admin.modifiers.index')
            ->with('status', "Đã lưu thay đổi cho nhóm \"{$group->name}\".");
    }

    public function toggle(Request $request, ModifierGroup $group): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $group->update(['is_active' => (bool) $validated['is_active']]);

        ActivityLogger::log('modifier.group_toggle', ($group->is_active ? 'Bật' : 'Tắt')." nhóm tùy chọn {$group->name}", [
            'subject' => $group,
            'meta' => ['status' => $group->is_active ? 'Hoạt động' : 'Tạm ẩn'],
        ]);

        return back()->with(
            'status',
            ($group->is_active ? 'Đã bật' : 'Đã tạm ẩn')." nhóm tùy chọn \"{$group->name}\"."
        );
    }

    public function destroy(ModifierGroup $group): RedirectResponse
    {
        $productCount = $group->products()->count();

        if ($productCount > 0) {
            return back()->with(
                'error',
                "Không thể xóa \"{$group->name}\": nhóm đang được gán cho {$productCount} món. "
                .'Hãy tạm ẩn nhóm hoặc gỡ liên kết món trước khi xóa.'
            );
        }

        $name = $group->name;
        $count = $group->modifiers()->count();

        DB::transaction(fn () => $group->delete());

        ActivityLogger::log('modifier.group_destroy', "Xóa nhóm tùy chọn {$name}", [
            'meta' => ['items' => $count],
        ]);

        return redirect()
            ->route('admin.modifiers.index')
            ->with('status', "Đã xóa nhóm \"{$name}\" và {$count} tùy chọn đi kèm.");
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        return [
            'name' => $data['name'],
            'selection_type' => $data['selection_type'],
            'min_select' => (int) $data['min_select'],
            'max_select' => (int) $data['max_select'],
            'sort_order' => (int) $data['sort_order'],
            'is_active' => (bool) $data['is_active'],
        ];
    }

    /**
     * Đồng bộ danh sách tùy chọn con: cập nhật dòng cũ, thêm dòng mới, xóa dòng bị bỏ.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function syncModifiers(ModifierGroup $group, array $rows): void
    {
        $existing = $group->modifiers()->pluck('id')->all();
        $keep = [];

        foreach ($rows as $index => $row) {
            $id = isset($row['id']) ? (int) $row['id'] : 0;
            $payload = [
                'name' => $row['name'],
                'price' => $row['price'],
                'is_default' => (bool) $row['is_default'],
                'is_active' => (bool) $row['is_active'],
                'sort_order' => $index + 1,
            ];

            if ($id > 0 && in_array($id, $existing, true)) {
                $group->modifiers()->whereKey($id)->update($payload);
                $keep[] = $id;
            } else {
                $created = $group->modifiers()->create($payload);
                $keep[] = $created->id;
            }
        }

        $group->modifiers()->whereNotIn('id', $keep)->delete();
    }
}
