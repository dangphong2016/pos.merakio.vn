<?php

namespace Database\Seeders;

use App\Modules\Order\Models\Modifier;
use App\Modules\Order\Models\ModifierGroup;
use App\Modules\Order\Models\Product;
use Illuminate\Database\Seeder;

class ModifierSeeder extends Seeder
{
    public function run(): void
    {
        $groups = [
            [
                'name' => 'Mức đường',
                'selection_type' => ModifierGroup::TYPE_SINGLE,
                'min_select' => 1,
                'max_select' => 1,
                'sort_order' => 1,
                'modifiers' => [
                    ['name' => '100% đường', 'price' => 0, 'is_default' => true],
                    ['name' => '75% đường', 'price' => 0],
                    ['name' => '50% đường', 'price' => 0],
                    ['name' => '25% đường', 'price' => 0],
                    ['name' => '0% đường', 'price' => 0],
                ],
            ],
            [
                'name' => 'Mức đá',
                'selection_type' => ModifierGroup::TYPE_SINGLE,
                'min_select' => 1,
                'max_select' => 1,
                'sort_order' => 2,
                'modifiers' => [
                    ['name' => 'Đá bình thường', 'price' => 0, 'is_default' => true],
                    ['name' => 'Ít đá', 'price' => 0],
                    ['name' => 'Không đá', 'price' => 0],
                    ['name' => 'Đá riêng', 'price' => 0],
                ],
            ],
            [
                'name' => 'Topping',
                'selection_type' => ModifierGroup::TYPE_MULTIPLE,
                'min_select' => 0,
                'max_select' => 0,
                'sort_order' => 3,
                'modifiers' => [
                    ['name' => 'Trân châu đen', 'price' => 8000],
                    ['name' => 'Trân châu trắng', 'price' => 8000],
                    ['name' => 'Thạch phô mai', 'price' => 10000],
                    ['name' => 'Pudding trứng', 'price' => 10000],
                    ['name' => 'Kem cheese', 'price' => 12000],
                ],
            ],
        ];

        $saved = [];

        foreach ($groups as $groupData) {
            $group = ModifierGroup::updateOrCreate(
                ['name' => $groupData['name']],
                [
                    'selection_type' => $groupData['selection_type'],
                    'min_select' => $groupData['min_select'],
                    'max_select' => $groupData['max_select'],
                    'sort_order' => $groupData['sort_order'],
                    'is_active' => true,
                ],
            );

            foreach ($groupData['modifiers'] as $index => $modifierData) {
                Modifier::updateOrCreate(
                    [
                        'modifier_group_id' => $group->id,
                        'name' => $modifierData['name'],
                    ],
                    [
                        'price' => $modifierData['price'],
                        'is_default' => $modifierData['is_default'] ?? false,
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ],
                );
            }

            $saved[] = $group;
        }

        Product::query()
            ->where('type', 'recipe')
            ->get()
            ->each(function (Product $product) use ($saved) {
                $product->modifierGroups()->syncWithoutDetaching(
                    collect($saved)->mapWithKeys(fn (ModifierGroup $group) => [$group->id => ['sort_order' => $group->sort_order]])->all()
                );
            });
    }
}
