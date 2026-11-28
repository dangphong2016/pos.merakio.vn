<?php

namespace App\Modules\Stock\Support;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\Product;
use App\Modules\Order\Models\ProductVariant;

/**
 * Tổng hợp tồn kho theo góc nhìn "khả dụng" = tồn thực - lượng đang giữ bởi các
 * đơn chưa thanh toán (POS nháp + QR khách tự gọi).
 *
 * Nhờ vậy thu ngân/pha chế thấy được phần nguyên liệu sắp bị dùng cho các đơn
 * đang mở, tránh bán vượt và tránh chốt đơn QR khi nguyên liệu không còn đủ.
 *
 * Toàn bộ số liệu ở đây là chỉ đọc: không ghi bảng, không tạo stock_movements.
 */
final class StockAlertService
{
    /** @var array{ingredient: array<int, float>, product: array<int, float>}|null */
    private static ?array $reservedCache = null;

    private static ?array $countCache = null;

    public static function flush(): void
    {
        self::$reservedCache = null;
        self::$countCache = null;
    }

    /**
     * Lượng nguyên liệu / sản phẩm direct đang bị giữ bởi các đơn mở.
     *
     * @return array{ingredient: array<int, float>, product: array<int, float>}
     */
    public static function reservedMap(?int $excludeOrderId = null): array
    {
        if ($excludeOrderId === null && self::$reservedCache !== null) {
            return self::$reservedCache;
        }

        $orders = Order::query()
            ->open()
            ->when($excludeOrderId, fn ($query) => $query->whereKeyNot($excludeOrderId))
            ->with(['items.product', 'items.variant.recipes'])
            ->get();

        $map = ['ingredient' => [], 'product' => []];

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                $quantity = (float) $item->quantity;

                if ($quantity <= 0) {
                    continue;
                }

                $product = $item->product;

                if (! $product) {
                    continue;
                }

                if ($product->isDirect()) {
                    $map['product'][$product->id] = ($map['product'][$product->id] ?? 0) + $quantity;

                    continue;
                }

                if ($product->isRecipe() && $item->variant) {
                    foreach ($item->variant->recipes as $recipe) {
                        if (! $recipe->ingredient_id) {
                            continue;
                        }

                        $map['ingredient'][$recipe->ingredient_id] = ($map['ingredient'][$recipe->ingredient_id] ?? 0)
                            + (float) $recipe->base_quantity * $quantity;
                    }
                }
            }
        }

        if ($excludeOrderId === null) {
            self::$reservedCache = $map;
        }

        return $map;
    }

    /**
     * Danh sách mặt hàng kèm tồn / đang giữ / khả dụng và trạng thái cảnh báo.
     *
     * @return array{ingredients: array<int, array<string, mixed>>, products: array<int, array<string, mixed>>, stats: array<string, int|float>}
     */
    public static function overview(string $q = '', string $state = ''): array
    {
        $reserved = self::reservedMap();
        $q = trim($q);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        $ingredients = Ingredient::query()
            ->with('baseUnit')
            ->when($q !== '', function ($query) use ($like) {
                $query->where(fn ($inner) => $inner->where('name', 'like', $like)->orWhere('code', 'like', $like));
            })
            ->orderBy('name')
            ->get()
            ->map(function (Ingredient $ingredient) use ($reserved) {
                $stock = (float) $ingredient->stock_quantity;
                $held = (float) ($reserved['ingredient'][$ingredient->id] ?? 0);
                $available = round($stock - $held, 4);
                $threshold = (float) $ingredient->low_stock_threshold;

                return [
                    'id' => $ingredient->id,
                    'code' => $ingredient->code,
                    'name' => $ingredient->name,
                    'unit' => $ingredient->unitSymbol,
                    'stock' => $stock,
                    'reserved' => $held,
                    'available' => $available,
                    'threshold' => $threshold,
                    'state' => self::stateOf($available, $threshold),
                ];
            })
            ->values()
            ->all();

        $products = Product::query()
            ->where('type', Product::TYPE_DIRECT)
            ->when($q !== '', function ($query) use ($like) {
                $query->where(fn ($inner) => $inner->where('name', 'like', $like)->orWhere('code', 'like', $like));
            })
            ->orderBy('name')
            ->get()
            ->map(function (Product $product) use ($reserved) {
                $stock = (float) $product->stock_quantity;
                $held = (float) ($reserved['product'][$product->id] ?? 0);
                $available = round($stock - $held, 4);
                $threshold = (float) $product->low_stock_threshold;

                return [
                    'id' => $product->id,
                    'code' => $product->code,
                    'name' => $product->name,
                    'unit' => 'phần',
                    'stock' => $stock,
                    'reserved' => $held,
                    'available' => $available,
                    'threshold' => $threshold,
                    'state' => self::stateOf($available, $threshold),
                ];
            })
            ->values()
            ->all();

        if ($state !== '') {
            $ingredients = array_values(array_filter($ingredients, fn ($row) => $row['state'] === $state));
            $products = array_values(array_filter($products, fn ($row) => $row['state'] === $state));
        }

        $all = array_merge($ingredients, $products);

        return [
            'ingredients' => $ingredients,
            'products' => $products,
            'stats' => [
                'out' => count(array_filter($all, fn ($row) => $row['state'] === 'out')),
                'low' => count(array_filter($all, fn ($row) => $row['state'] === 'low')),
                'held' => count(array_filter($all, fn ($row) => $row['reserved'] > 0)),
            ],
        ];
    }

    /** @return array{out: int, low: int, held: int} */
    public static function counts(): array
    {
        if (self::$countCache !== null) {
            return self::$countCache;
        }

        $overview = self::overview();

        return self::$countCache = [
            'out' => (int) $overview['stats']['out'],
            'low' => (int) $overview['stats']['low'],
            'held' => (int) $overview['stats']['held'],
        ];
    }

    /**
     * Nguyên liệu / sản phẩm direct mà một dòng món sẽ dùng.
     *
     * @return array{ingredient: array<int, float>, product: array<int, float>}
     */
    public static function requirementsForVariant(ProductVariant $variant, float $quantity): array
    {
        $need = ['ingredient' => [], 'product' => []];

        if ($quantity <= 0) {
            return $need;
        }

        $product = $variant->product;

        if (! $product) {
            return $need;
        }

        if ($product->isDirect()) {
            $need['product'][$product->id] = $quantity;

            return $need;
        }

        if (! $product->isRecipe()) {
            return $need;
        }

        $variant->loadMissing('recipes');

        foreach ($variant->recipes as $recipe) {
            if (! $recipe->ingredient_id) {
                continue;
            }

            $need['ingredient'][$recipe->ingredient_id] = ($need['ingredient'][$recipe->ingredient_id] ?? 0)
                + (float) $recipe->base_quantity * $quantity;
        }

        return $need;
    }

    public static function stockOf(string $type, int $id): float
    {
        return $type === 'ingredient'
            ? (float) Ingredient::query()->whereKey($id)->value('stock_quantity')
            : (float) Product::query()->whereKey($id)->value('stock_quantity');
    }

    public static function nameOf(string $type, int $id): string
    {
        return $type === 'ingredient'
            ? (string) Ingredient::query()->whereKey($id)->value('name')
            : (string) Product::query()->whereKey($id)->value('name');
    }

    public static function unitOf(string $type, int $id): string
    {
        if ($type !== 'ingredient') {
            return 'phần';
        }

        return (string) (Ingredient::query()->with('baseUnit')->find($id)?->unitSymbol ?? '');
    }

    private static function stateOf(float $available, float $threshold): string
    {
        if ($available <= 0) {
            return 'out';
        }

        return $threshold > 0 && $available <= $threshold ? 'low' : 'ok';
    }
}
