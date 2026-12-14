<?php

namespace App\Modules\Stock\Support;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Product;

/**
 * Payload cho phần "Hàng hóa" của phiếu kho (nhập/xuất).
 *
 * Form dùng @js() để nhúng thẳng vào Alpine: nguyên liệu kèm danh sách đơn vị
 * quy đổi (đơn vị cơ sở đứng đầu) và sản phẩm bán trực tiếp. Dùng chung cho
 * ReceiptController và IssueController để hai form luôn cùng cấu trúc dữ liệu.
 */
class StockLinePayload
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function ingredients(): array
    {
        return Ingredient::query()
            ->with(['group', 'baseUnit', 'conversions.unit'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function (Ingredient $ingredient) {
                $units = $ingredient->conversions
                    ->map(fn ($conversion) => [
                        'id' => (int) $conversion->unit_id,
                        'symbol' => (string) ($conversion->unit?->symbol ?? ''),
                        'name' => (string) ($conversion->unit?->name ?? ''),
                        'factor' => (float) $conversion->conversion_factor,
                        'is_base' => (int) $conversion->unit_id === (int) $ingredient->unit_id,
                    ])
                    ->all();

                // Đơn vị cơ sở luôn đứng đầu, sau đó tăng dần theo hệ số quy đổi.
                usort($units, function (array $a, array $b) {
                    if ($a['is_base'] !== $b['is_base']) {
                        return $a['is_base'] ? -1 : 1;
                    }

                    return $a['factor'] <=> $b['factor'];
                });

                // Đảm bảo đơn vị cơ sở luôn có mặt, kể cả khi chưa khai báo quy đổi.
                if (! collect($units)->contains(fn ($unit) => $unit['is_base'])) {
                    array_unshift($units, [
                        'id' => (int) $ingredient->unit_id,
                        'symbol' => $ingredient->unitSymbol,
                        'name' => (string) ($ingredient->baseUnit?->name ?? ''),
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
                    'units' => array_values($units),
                    'stock' => (float) $ingredient->stock_quantity,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function products(): array
    {
        return Product::query()
            ->where('type', Product::TYPE_DIRECT)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product) => [
                'id' => (int) $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'stock' => (float) $product->stock_quantity,
            ])
            ->values()
            ->all();
    }
}
