<?php

namespace App\Modules\Stock\Support;

use App\Modules\Ingredient\Models\Ingredient;
use App\Modules\Ingredient\Models\IngredientUnit;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\Product;
use App\Modules\Stock\Models\StockIssue;
use App\Modules\Stock\Models\StockIssueItem;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\Models\StockReceipt;
use App\Modules\Stock\Models\StockReceiptItem;
use App\Modules\Stock\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ghi nhận mọi biến động kho theo một đường duy nhất:
 *
 *   thay đổi tồn (ingredients.stock_quantity / products.stock_quantity)
 *   + một dòng stock_movements (không bao giờ sửa/xóa)
 *
 * Nhờ vậy phiếu nhập, phiếu xuất, bán hàng, hoàn trả và điều chỉnh đều để lại
 * dấu vết giống nhau và số dư sau mỗi giao dịch luôn tra được.
 */
final class StockService
{
    /**
     * Lập phiếu nhập kho.
     *
     * @param  array{warehouse_id:int, supplier_id?:int|null, supplier?:string|null, receipt_date:string, note?:string|null, created_by?:int|null, lines:array<int, array<string, mixed>>}  $data
     */
    public static function receive(array $data): StockReceipt
    {
        return DB::transaction(function () use ($data) {
            $lines = self::prepareLines($data['lines'], true);

            $receipt = StockReceipt::createWithCode([
                'warehouse_id' => (int) $data['warehouse_id'],
                'supplier_id' => $data['supplier_id'] ?? null,
                'supplier' => $data['supplier'] ?? null,
                'receipt_date' => $data['receipt_date'],
                'note' => $data['note'] ?? null,
                'total_quantity' => 0,
                'total_amount' => 0,
                'created_by' => $data['created_by'] ?? auth()->id(),
            ]);

            $totalQuantity = 0.0;
            $totalAmount = 0.0;

            foreach ($lines as $line) {
                $movement = self::applyIncoming($line, [
                    'warehouse_id' => $receipt->warehouse_id,
                    'source' => StockMovement::SOURCE_PURCHASE,
                    'source_type' => class_basename(StockReceipt::class),
                    'source_id' => $receipt->id,
                    'source_code' => $receipt->code,
                    'note' => 'Nhập kho theo phiếu '.$receipt->code,
                    'created_by' => $receipt->created_by,
                ]);

                $receipt->items()->create([
                    'item_type' => $line['item_type'],
                    'ingredient_id' => $line['ingredient_id'],
                    'product_id' => $line['product_id'],
                    'unit_id' => $line['unit_id'],
                    'unit_name' => $line['unit_name'],
                    'quantity' => $line['quantity'],
                    'conversion_factor' => $line['conversion_factor'],
                    'base_quantity' => $line['base_quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'line_total' => $line['line_total'],
                    'note' => $line['note'],
                ]);

                $totalQuantity += $line['base_quantity'];
                $totalAmount += $line['line_total'];
            }

            $receipt->update([
                'total_quantity' => round($totalQuantity, 4),
                'total_amount' => round($totalAmount, 2),
            ]);

            return $receipt->refresh()->load(['items.ingredient', 'items.product', 'warehouse', 'supplierModel', 'creator']);
        });
    }

    /**
     * Lập phiếu xuất kho chủ động. Chặn xuất vượt tồn để tồn kho không bị âm
     * bởi thao tác tay (bán hàng vẫn được phép âm để không chặn quầy).
     *
     * @param  array{warehouse_id:int, reason?:string|null, issue_date:string, note?:string|null, created_by?:int|null, lines:array<int, array<string, mixed>>}  $data
     */
    public static function issue(array $data): StockIssue
    {
        return DB::transaction(function () use ($data) {
            $lines = self::prepareLines($data['lines'], false);

            $issue = StockIssue::createWithCode([
                'warehouse_id' => (int) $data['warehouse_id'],
                'reason' => $data['reason'] ?? null,
                'issue_date' => $data['issue_date'],
                'note' => $data['note'] ?? null,
                'total_quantity' => 0,
                'total_amount' => 0,
                'created_by' => $data['created_by'] ?? auth()->id(),
            ]);

            $totalQuantity = 0.0;
            $totalAmount = 0.0;

            foreach ($lines as $line) {
                $movement = self::applyOutgoing($line, [
                    'warehouse_id' => $issue->warehouse_id,
                    'source' => StockMovement::SOURCE_ISSUE,
                    'source_type' => class_basename(StockIssue::class),
                    'source_id' => $issue->id,
                    'source_code' => $issue->code,
                    'note' => 'Xuất kho theo phiếu '.$issue->code,
                    'created_by' => $issue->created_by,
                ], true);

                $issue->items()->create([
                    'item_type' => $line['item_type'],
                    'ingredient_id' => $line['ingredient_id'],
                    'product_id' => $line['product_id'],
                    'unit_id' => $line['unit_id'],
                    'unit_name' => $line['unit_name'],
                    'quantity' => $line['quantity'],
                    'conversion_factor' => $line['conversion_factor'],
                    'base_quantity' => $line['base_quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'line_total' => $line['line_total'],
                    'note' => $line['note'],
                ]);

                $totalQuantity += $line['base_quantity'];
                $totalAmount += $line['line_total'];
            }

            $issue->update([
                'total_quantity' => round($totalQuantity, 4),
                'total_amount' => round($totalAmount, 2),
            ]);

            return $issue->refresh()->load(['items.ingredient', 'items.product', 'warehouse', 'creator']);
        });
    }

    /**
     * Điều chỉnh nhanh tồn kho (kiểm kê). $delta dương = tăng, âm = giảm.
     */
    public static function adjust(
        string $itemType,
        int $itemId,
        float $delta,
        ?string $reason,
        ?int $userId = null,
        ?int $warehouseId = null,
    ): StockMovement {
        if (abs($delta) < 0.0001) {
            throw ValidationException::withMessages(['delta' => 'Số lượng điều chỉnh phải khác 0.']);
        }

        return DB::transaction(function () use ($itemType, $itemId, $delta, $reason, $userId, $warehouseId) {
            $line = $itemType === StockMovement::TYPE_INGREDIENT
                ? self::ingredientLine($itemId, null, abs($delta), 0.0, true, null, true)
                : self::productLine($itemId, abs($delta), 0.0, null, true);

            $meta = [
                'warehouse_id' => $warehouseId ?? Warehouse::defaultId(),
                'source' => StockMovement::SOURCE_ADJUST,
                'source_type' => null,
                'source_id' => null,
                'source_code' => null,
                'note' => $reason ?: 'Điều chỉnh tồn kho',
                'created_by' => $userId ?? auth()->id(),
            ];

            return $delta > 0
                ? self::applyIncoming($line, $meta)
                : self::applyOutgoing($line, $meta, false);
        });
    }

    public static function setThreshold(string $itemType, int $itemId, float $threshold): void
    {
        $threshold = max(0, $threshold);

        if ($itemType === StockMovement::TYPE_INGREDIENT) {
            Ingredient::query()->whereKey($itemId)->update(['low_stock_threshold' => $threshold]);

            return;
        }

        Product::query()->whereKey($itemId)->update(['low_stock_threshold' => $threshold]);
    }

    /**
     * Trừ kho khi thanh toán đơn: direct trừ sản phẩm, recipe trừ từng nguyên
     * liệu theo công thức. Không chặn bán khi thiếu tồn — chỉ ghi nhận để cảnh
     * báo, tránh làm gián đoạn quầy.
     *
     * Mọi bút toán bán hàng đều ghi warehouse_id = kho mặc định của POS
     * (Cài đặt → Kho & nguyên liệu; xem Warehouse::default()).
     *
     * @return array<int, array{label: string, unit: string, state: string, before: float, after: float}>
     *         Các mặt hàng vừa chạm ngưỡng / hết hàng do đơn này.
     */
    public static function deductForOrder(Order $order, ?int $warehouseId = null): array
    {
        if (! (bool) config('pos.stock.auto_deduct', true)) {
            return [];
        }

        $already = StockMovement::query()
            ->where('source', StockMovement::SOURCE_SALE)
            ->where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->exists();

        if ($already) {
            return [];
        }

        $order->loadMissing(['items.product', 'items.variant.recipes.ingredient']);

        $saleWarehouseId = $warehouseId ?? Warehouse::defaultId();

        return DB::transaction(function () use ($order, $saleWarehouseId) {
            $affected = [];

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
                    $line = self::productLine($product->id, $quantity, 0.0, null, true);
                    $movement = self::applyOutgoing($line, [
                        'warehouse_id' => $saleWarehouseId,
                        'source' => StockMovement::SOURCE_SALE,
                        'source_type' => 'Order',
                        'source_id' => $order->id,
                        'source_code' => $order->code,
                        'note' => 'Bán hàng đơn '.$order->code,
                        'created_by' => auth()->id(),
                    ], false);

                    $affected[] = self::lowStockAlert(
                        $product->name,
                        'phần',
                        (float) $movement->balance_after + (float) $movement->quantity,
                        (float) $movement->balance_after,
                        (float) $product->low_stock_threshold,
                    );

                    continue;
                }

                if (! $product->isRecipe() || ! $item->variant) {
                    continue;
                }

                foreach ($item->variant->recipes as $recipe) {
                    if (! $recipe->ingredient) {
                        continue;
                    }

                    $baseQuantity = (float) $recipe->base_quantity * $quantity;

                    if ($baseQuantity <= 0) {
                        continue;
                    }

                    $line = self::ingredientLine(
                        $recipe->ingredient_id,
                        null, // base_quantity đã ở đơn vị cơ sở
                        $baseQuantity,
                        (float) $recipe->ingredient->reference_price,
                        true,
                        null,
                        false,
                    );

                    $movement = self::applyOutgoing($line, [
                        'warehouse_id' => $saleWarehouseId,
                        'source' => StockMovement::SOURCE_SALE,
                        'source_type' => 'Order',
                        'source_id' => $order->id,
                        'source_code' => $order->code,
                        'note' => 'Bán hàng đơn '.$order->code.' — '.$item->name,
                        'created_by' => auth()->id(),
                    ], false);

                    $affected[] = self::lowStockAlert(
                        (string) $recipe->ingredient->name,
                        (string) $recipe->ingredient->unitSymbol,
                        (float) $movement->balance_after + (float) $movement->quantity,
                        (float) $movement->balance_after,
                        (float) $recipe->ingredient->low_stock_threshold,
                    );
                }
            }

            return array_values(array_filter($affected));
        });
    }

    /**
     * @return array{label: string, unit: string, state: string, before: float, after: float}|null
     */
    private static function lowStockAlert(string $label, string $unit, float $before, float $after, float $threshold): ?array
    {
        if ($after <= 0 && $before > 0) {
            return ['label' => $label, 'unit' => $unit, 'state' => 'out', 'before' => $before, 'after' => $after];
        }

        if ($threshold > 0 && $before > $threshold && $after <= $threshold) {
            return ['label' => $label, 'unit' => $unit, 'state' => 'low', 'before' => $before, 'after' => $after];
        }

        return null;
    }

    /**
     * Hoàn kho khi đơn được hoàn tiền toàn bộ: direct cộng lại sản phẩm, recipe
     * cộng lại từng nguyên liệu theo công thức.
     *
     * Hàng hoàn nhập lại đúng kho mặc định của POS hiện tại (cùng kho đã xuất
     * khi bán, trừ khi quản lý đã đổi cấu hình kho sau khi bán đơn đó).
     */
    public static function restockOrder(Order $order, ?string $refundCode = null, ?int $warehouseId = null): void
    {
        $already = StockMovement::query()
            ->where('source', StockMovement::SOURCE_REFUND)
            ->where('source_type', 'Order')
            ->where('source_id', $order->id)
            ->exists();

        if ($already) {
            return;
        }

        $order->loadMissing(['items.product', 'items.variant.recipes.ingredient']);

        $refundWarehouseId = $warehouseId ?? Warehouse::defaultId();

        DB::transaction(function () use ($order, $refundCode, $refundWarehouseId) {
            foreach ($order->items as $item) {
                $quantity = (float) $item->quantity;

                if ($quantity <= 0) {
                    continue;
                }

                $product = $item->product;

                if (! $product) {
                    continue;
                }

                $note = 'Hoàn trả đơn '.$order->code.($refundCode ? ' — phiếu '.$refundCode : '');

                if ($product->isDirect()) {
                    $line = self::productLine($product->id, $quantity, 0.0, null, true);

                    self::applyIncoming($line, [
                        'warehouse_id' => $refundWarehouseId,
                        'source' => StockMovement::SOURCE_REFUND,
                        'source_type' => 'Order',
                        'source_id' => $order->id,
                        'source_code' => $order->code,
                        'note' => $note,
                        'created_by' => auth()->id(),
                    ]);

                    continue;
                }

                if (! $product->isRecipe() || ! $item->variant) {
                    continue;
                }

                foreach ($item->variant->recipes as $recipe) {
                    if (! $recipe->ingredient) {
                        continue;
                    }

                    $baseQuantity = (float) $recipe->base_quantity * $quantity;

                    if ($baseQuantity <= 0) {
                        continue;
                    }

                    $line = self::ingredientLine(
                        $recipe->ingredient_id,
                        null, // base_quantity đã ở đơn vị cơ sở
                        $baseQuantity,
                        (float) $recipe->ingredient->reference_price,
                        true,
                        null,
                        false,
                    );

                    self::applyIncoming($line, [
                        'warehouse_id' => $refundWarehouseId,
                        'source' => StockMovement::SOURCE_REFUND,
                        'source_type' => 'Order',
                        'source_id' => $order->id,
                        'source_code' => $order->code,
                        'note' => $note.' — '.$item->name,
                        'created_by' => auth()->id(),
                    ]);
                }
            }
        });
    }

    /**
     * Chuẩn hóa các dòng người dùng nhập thành dòng có sẵn số quy đổi và giá.
     *
     * @param  array<int, array<string, mixed>>  $rawLines
     * @return array<int, array<string, mixed>>
     */
    private static function prepareLines(array $rawLines, bool $withCost): array
    {
        $lines = [];

        foreach ($rawLines as $index => $raw) {
            $type = (string) ($raw['item_type'] ?? '');
            $quantity = (float) ($raw['quantity'] ?? 0);
            $unitCost = $withCost ? (float) ($raw['unit_cost'] ?? 0) : (float) ($raw['unit_cost'] ?? 0);

            if ($quantity <= 0) {
                throw ValidationException::withMessages([
                    "lines.$index.quantity" => 'Số lượng phải lớn hơn 0.',
                ]);
            }

            if ($type === StockMovement::TYPE_INGREDIENT) {
                $lines[] = self::ingredientLine(
                    (int) ($raw['ingredient_id'] ?? 0),
                    isset($raw['unit_id']) ? (int) $raw['unit_id'] : null,
                    $quantity,
                    $unitCost,
                    $withCost,
                    $raw['note'] ?? null,
                    ! $withCost,
                );

                continue;
            }

            if ($type === StockMovement::TYPE_PRODUCT) {
                $lines[] = self::productLine(
                    (int) ($raw['product_id'] ?? 0),
                    $quantity,
                    $withCost ? $unitCost : $unitCost,
                    $raw['note'] ?? null,
                    ! $withCost,
                );

                continue;
            }

            throw ValidationException::withMessages([
                "lines.$index.item_type" => 'Loại hàng hóa không hợp lệ.',
            ]);
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Phiếu phải có ít nhất một dòng hàng hóa.']);
        }

        // Khóa theo thứ tự cố định để hai phiếu đồng thời không deadlock.
        usort($lines, function (array $a, array $b) {
            return [$a['item_type'], $a['ingredient_id'] ?? $a['product_id']]
                <=> [$b['item_type'], $b['ingredient_id'] ?? $b['product_id']];
        });

        return $lines;
    }

    /**
     * @return array<string, mixed>
     */
    private static function ingredientLine(
        int $ingredientId,
        ?int $unitId,
        float $quantity,
        float $unitCost,
        bool $costIsPerInputUnit,
        ?string $note = null,
        bool $useReferenceCost = false,
    ): array {
        $ingredient = Ingredient::query()->find($ingredientId);

        if (! $ingredient) {
            throw ValidationException::withMessages(['lines' => 'Nguyên liệu không tồn tại hoặc đã bị xóa.']);
        }

        $unitId = $unitId ?: (int) $ingredient->unit_id;
        $conversion = $ingredient->conversionFor($unitId);
        $factor = (float) ($conversion?->conversion_factor ?? 0);

        if ($unitId === (int) $ingredient->unit_id) {
            $factor = 1.0;
        }

        if ($factor <= 0) {
            throw ValidationException::withMessages([
                'lines' => 'Đơn vị nhập không hợp lệ cho nguyên liệu '.$ingredient->name.'.',
            ]);
        }

        if ($useReferenceCost) {
            // Phiếu xuất: lấy giá tham chiếu làm giá vốn để tính giá trị hao hụt.
            $unitCost = round((float) $ingredient->reference_price * $factor, 2);
        }

        $baseQuantity = round($quantity * $factor, 4);
        $baseCost = $costIsPerInputUnit && $factor > 0 ? $unitCost / $factor : $unitCost;

        return [
            'item_type' => StockMovement::TYPE_INGREDIENT,
            'ingredient_id' => (int) $ingredient->id,
            'product_id' => null,
            'unit_id' => $conversion?->unit_id ?? $ingredient->unit_id,
            'unit_name' => (string) ($conversion?->unit?->symbol ?? $ingredient->unitSymbol),
            'quantity' => $quantity,
            'conversion_factor' => $factor,
            'base_quantity' => $baseQuantity,
            'unit_cost' => round($baseCost, 2),
            'line_total' => round($quantity * $unitCost, 2),
            'note' => $note,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function productLine(
        int $productId,
        float $quantity,
        float $unitCost,
        ?string $note = null,
        bool $deriveCost = false,
    ): array
    {
        $product = Product::query()->find($productId);

        if (! $product) {
            throw ValidationException::withMessages(['lines' => 'Sản phẩm không tồn tại hoặc đã bị xóa.']);
        }

        if (! $product->isDirect()) {
            throw ValidationException::withMessages([
                'lines' => 'Sản phẩm '.$product->name.' không phải loại bán trực tiếp (direct) nên không quản lý tồn kho.',
            ]);
        }

        if ($deriveCost && $unitCost <= 0) {
            // Giá vốn gần nhất từ phiếu nhập để bút toán bán/xuất có giá trị.
            $unitCost = (float) (StockReceiptItem::query()
                ->where('item_type', StockMovement::TYPE_PRODUCT)
                ->where('product_id', $product->id)
                ->orderByDesc('id')
                ->value('unit_cost') ?? 0);
        }

        return [
            'item_type' => StockMovement::TYPE_PRODUCT,
            'ingredient_id' => null,
            'product_id' => (int) $product->id,
            'unit_id' => null,
            'unit_name' => 'phần',
            'quantity' => round($quantity, 4),
            'conversion_factor' => 1,
            'base_quantity' => round($quantity, 4),
            'unit_cost' => round($unitCost, 2),
            'line_total' => round($quantity * $unitCost, 2),
            'note' => $note,
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $meta
     */
    private static function applyIncoming(array $line, array $meta): StockMovement
    {
        if ($line['item_type'] === StockMovement::TYPE_INGREDIENT) {
            $ingredient = Ingredient::query()->lockForUpdate()->findOrFail($line['ingredient_id']);
            $before = (float) $ingredient->stock_quantity;
            $after = round($before + $line['base_quantity'], 4);

            $ingredient->stock_quantity = $after;
            $ingredient->save();

            return StockMovement::create([
                'warehouse_id' => $meta['warehouse_id'] ?? null,
                'item_type' => StockMovement::TYPE_INGREDIENT,
                'ingredient_id' => $ingredient->id,
                'product_id' => null,
                'direction' => StockMovement::DIRECTION_IN,
                'source' => $meta['source'],
                'source_type' => $meta['source_type'] ?? null,
                'source_id' => $meta['source_id'] ?? null,
                'source_code' => $meta['source_code'] ?? null,
                'quantity' => $line['base_quantity'],
                'unit_id' => $ingredient->unit_id,
                'unit_cost' => $line['unit_cost'],
                'amount' => $line['line_total'],
                'balance_after' => $after,
                'note' => $meta['note'] ?? null,
                'created_by' => $meta['created_by'] ?? auth()->id(),
            ]);
        }

        $product = Product::query()->lockForUpdate()->findOrFail($line['product_id']);
        $before = (float) $product->stock_quantity;
        $after = round($before + $line['base_quantity'], 4);

        $product->stock_quantity = $after;
        $product->save();

        return StockMovement::create([
            'warehouse_id' => $meta['warehouse_id'] ?? null,
            'item_type' => StockMovement::TYPE_PRODUCT,
            'ingredient_id' => null,
            'product_id' => $product->id,
            'direction' => StockMovement::DIRECTION_IN,
            'source' => $meta['source'],
            'source_type' => $meta['source_type'] ?? null,
            'source_id' => $meta['source_id'] ?? null,
            'source_code' => $meta['source_code'] ?? null,
            'quantity' => $line['base_quantity'],
            'unit_id' => null,
            'unit_cost' => $line['unit_cost'],
            'amount' => $line['line_total'],
            'balance_after' => $after,
            'note' => $meta['note'] ?? null,
            'created_by' => $meta['created_by'] ?? auth()->id(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $meta
     */
    private static function applyOutgoing(array $line, array $meta, bool $guardStock): StockMovement
    {
        if ($line['item_type'] === StockMovement::TYPE_INGREDIENT) {
            $ingredient = Ingredient::query()->lockForUpdate()->findOrFail($line['ingredient_id']);
            $before = (float) $ingredient->stock_quantity;
            $after = round($before - $line['base_quantity'], 4);

            if ($guardStock && $after < -0.0001) {
                throw ValidationException::withMessages([
                    'lines' => 'Không đủ tồn kho '.$ingredient->name.': còn '
                        .Ingredient::formatQuantity($before, 4).' '.$ingredient->unitSymbol
                        .', cần '.Ingredient::formatQuantity($line['base_quantity'], 4).' '.$ingredient->unitSymbol.'.',
                ]);
            }

            $ingredient->stock_quantity = $after;
            $ingredient->save();

            $unitCost = $line['unit_cost'] > 0 ? $line['unit_cost'] : (float) $ingredient->reference_price;

            return StockMovement::create([
                'warehouse_id' => $meta['warehouse_id'] ?? null,
                'item_type' => StockMovement::TYPE_INGREDIENT,
                'ingredient_id' => $ingredient->id,
                'product_id' => null,
                'direction' => StockMovement::DIRECTION_OUT,
                'source' => $meta['source'],
                'source_type' => $meta['source_type'] ?? null,
                'source_id' => $meta['source_id'] ?? null,
                'source_code' => $meta['source_code'] ?? null,
                'quantity' => $line['base_quantity'],
                'unit_id' => $ingredient->unit_id,
                'unit_cost' => round($unitCost, 2),
                'amount' => round($line['base_quantity'] * $unitCost, 2),
                'balance_after' => $after,
                'note' => $meta['note'] ?? null,
                'created_by' => $meta['created_by'] ?? auth()->id(),
            ]);
        }

        $product = Product::query()->lockForUpdate()->findOrFail($line['product_id']);
        $before = (float) $product->stock_quantity;
        $after = round($before - $line['base_quantity'], 4);

        if ($guardStock && $after < -0.0001) {
            throw ValidationException::withMessages([
                'lines' => 'Không đủ tồn kho '.$product->name.': còn '
                    .Ingredient::formatQuantity($before, 4).' phần, cần '
                    .Ingredient::formatQuantity($line['base_quantity'], 4).' phần.',
            ]);
        }

        $product->stock_quantity = $after;
        $product->save();

        return StockMovement::create([
            'warehouse_id' => $meta['warehouse_id'] ?? null,
            'item_type' => StockMovement::TYPE_PRODUCT,
            'ingredient_id' => null,
            'product_id' => $product->id,
            'direction' => StockMovement::DIRECTION_OUT,
            'source' => $meta['source'],
            'source_type' => $meta['source_type'] ?? null,
            'source_id' => $meta['source_id'] ?? null,
            'source_code' => $meta['source_code'] ?? null,
            'quantity' => $line['base_quantity'],
            'unit_id' => null,
            'unit_cost' => round($line['unit_cost'], 2),
            'amount' => round($line['line_total'], 2),
            'balance_after' => $after,
            'note' => $meta['note'] ?? null,
            'created_by' => $meta['created_by'] ?? auth()->id(),
        ]);
    }
}
