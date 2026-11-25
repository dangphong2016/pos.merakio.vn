<?php

namespace App\Modules\Order\Support;

use App\Modules\Order\Models\Modifier;
use App\Modules\Order\Models\ModifierGroup;
use App\Modules\Order\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Validates a modifier selection against the groups attached to a product
 * and computes the price delta that must be added to the variant price.
 */
class ModifierSelection
{
    /**
     * @param  array<int, int|string>  $selectedIds
     * @return array{modifiers: Collection<int, Modifier>, lines: array<int, array<string, mixed>>, price: float, key: ?string}
     */
    public static function resolve(Product $product, array $selectedIds): array
    {
        $selectedIds = collect($selectedIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $groups = $product->modifierGroups()
            ->where('is_active', true)
            ->with(['modifiers' => fn ($query) => $query->where('is_active', true)])
            ->get();

        if ($groups->isEmpty()) {
            if ($selectedIds->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'modifiers' => 'Món này không có tuỳ chọn đi kèm.',
                ]);
            }

            return ['modifiers' => collect(), 'lines' => [], 'price' => 0.0, 'key' => null];
        }

        $allowed = $groups->flatMap->modifiers->keyBy('id');

        $unknown = $selectedIds->reject(fn ($id) => $allowed->has($id));
        if ($unknown->isNotEmpty()) {
            throw ValidationException::withMessages([
                'modifiers' => 'Tuỳ chọn không hợp lệ cho món này.',
            ]);
        }

        $picked = collect();

        foreach ($groups as $group) {
            $groupModifiers = $allowed->filter(fn (Modifier $modifier) => $modifier->modifier_group_id === $group->id);
            $chosen = $groupModifiers->filter(fn (Modifier $modifier) => $selectedIds->contains($modifier->id));
            $count = $chosen->count();
            $max = $group->isSingle() ? 1 : (int) $group->max_select;

            if ($count < (int) $group->min_select) {
                throw ValidationException::withMessages([
                    'modifiers' => self::label($group).': chọn ít nhất '.$group->min_select.' tuỳ chọn.',
                ]);
            }

            if ($max > 0 && $count > $max) {
                throw ValidationException::withMessages([
                    'modifiers' => self::label($group).': chọn tối đa '.$max.' tuỳ chọn.',
                ]);
            }

            $chosen->each(fn (Modifier $modifier) => $modifier->setRelation('group', $group));

            $picked = $picked->merge($chosen->values());
        }

        $key = $picked->pluck('id')->sort()->implode(',');

        $lines = $picked->map(fn (Modifier $modifier) => [
            'modifier_id' => $modifier->id,
            'group_name' => $modifier->group?->name,
            'name' => $modifier->name,
            'price' => (float) $modifier->price,
        ])->values()->all();

        return [
            'modifiers' => $picked->values(),
            'lines' => $lines,
            'price' => (float) $picked->sum(fn (Modifier $modifier) => (float) $modifier->price),
            'key' => $key !== '' ? $key : null,
        ];
    }

    private static function label(ModifierGroup $group): string
    {
        return '“'.$group->name.'”';
    }
}
