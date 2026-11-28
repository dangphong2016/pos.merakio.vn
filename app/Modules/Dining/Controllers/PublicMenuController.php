<?php

namespace App\Modules\Dining\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Dining\Requests\PublicOrderRequest;
use App\Modules\Dining\Support\MenuCatalog;
use App\Modules\Order\Models\DiningArea;
use App\Modules\Order\Models\DiningTable;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Order\Models\ProductVariant;
use App\Modules\Order\Support\BoardBroadcaster;
use App\Modules\Order\Support\ModifierSelection;
use App\Modules\Stock\Support\StockAlertService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Menu QR công khai tại bàn. Khách quét mã, chọn món và gửi thẳng vào module
 * Order: đơn dine_in gắn đúng bàn, món được đẩy xuống bếp ngay (status queued)
 * và nhân viên thấy đơn trên sơ đồ bàn như mọi đơn khác.
 */
class PublicMenuController extends Controller
{
    public function show(Request $request, string $token): View
    {
        $table = $this->resolveTable($token);

        $openOrder = Order::query()
            ->where('dining_table_id', $table->id)
            ->open()
            ->with(['items.modifiers'])
            ->latest('id')
            ->first();

        return view('dining::menu', [
            'table' => $table,
            'area' => $table->area,
            'catalog' => MenuCatalog::make(),
            'openOrder' => $openOrder,
            'restaurant' => config('app.name'),
            'closed' => ! $table->is_active || $table->area?->status !== DiningArea::STATUS_ACTIVE,
        ]);
    }

    public function store(PublicOrderRequest $request, string $token): JsonResponse|RedirectResponse
    {
        $table = $this->resolveTable($token);

        if (! $table->is_active || $table->area?->status !== DiningArea::STATUS_ACTIVE) {
            abort(410, 'Bàn này tạm ngưng phục vụ.');
        }

        $data = $request->validated();

        // Chuẩn bị trước: xác thực món + tùy chọn và chốt giá từ DB (không tin client).
        $prepared = [];

        foreach ($data['items'] as $row) {
            $variant = ProductVariant::query()
                ->with('product')
                ->where('is_active', true)
                ->find($row['variant_id']);

            if (! $variant || ! $variant->product || ! $variant->product->is_active) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items' => 'Có món vừa ngừng bán. Vui lòng tải lại menu và chọn lại.',
                ]);
            }

            $selection = ModifierSelection::resolve($variant->product, $row['modifiers'] ?? []);
            $unitPrice = (float) $variant->price + $selection['price'];

            $prepared[] = [
                'variant' => $variant,
                'quantity' => (float) $row['quantity'],
                'note' => $row['note'] ?? null,
                'selection' => $selection,
                'unit_price' => $unitPrice,
                'name' => $this->itemName($variant),
            ];
        }

        [$order, $addedCount] = DB::transaction(function () use ($table, $data, $prepared) {
            // Khóa bàn để hai khách gửi cùng lúc không sinh hai đơn mở.
            $lockedTable = DiningTable::query()->lockForUpdate()->findOrFail($table->id);

            $order = Order::query()
                ->where('dining_table_id', $lockedTable->id)
                ->open()
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $order) {
                try {
                    $order = Order::createWithCode([
                        'type' => Order::TYPE_DINE_IN,
                        'source' => Order::SOURCE_QR,
                        'channel' => Order::CHANNEL_DINE_IN,
                        'channel_type' => Order::CHANNEL_TYPE_OFFLINE,
                        'status' => Order::STATUS_PENDING,
                        'dining_table_id' => $lockedTable->id,
                        'customer_name' => $data['customer_name'] ?? null,
                        'note' => $data['note'] ?? null,
                        'created_by' => null,
                        'shift_id' => null,
                    ]);
                } catch (QueryException $e) {
                    if (! Order::isDuplicateOpenTable($e)) {
                        throw $e;
                    }

                    $order = Order::query()
                        ->where('dining_table_id', $lockedTable->id)
                        ->open()
                        ->latest('id')
                        ->lockForUpdate()
                        ->firstOrFail();
                }
            } else {
                if (filled($data['customer_name'] ?? null) && blank($order->customer_name)) {
                    $order->customer_name = $data['customer_name'];
                }

                if (filled($data['note'] ?? null)) {
                    $order->note = trim(($order->note ? $order->note.' · ' : '').$data['note']);
                }
            }

            // Giữ kho mềm: chặn khách gọi vượt phần khả dụng còn lại
            // (tồn thực - lượng đang giữ bởi các đơn chưa thanh toán khác).
            $this->assertStockAvailable($prepared, (int) $order->id);

            $added = 0;

            foreach ($prepared as $line) {
                /** @var ProductVariant $variant */
                $variant = $line['variant'];
                $selection = $line['selection'];

                $item = $order->items()
                    ->where('product_variant_id', $variant->id)
                    ->where(function ($query) use ($line) {
                        $line['note'] ? $query->where('note', $line['note']) : $query->whereNull('note');
                    })
                    ->where(function ($query) use ($selection) {
                        $selection['key'] ? $query->where('modifiers_key', $selection['key']) : $query->whereNull('modifiers_key');
                    })
                    ->first();

                if ($item) {
                    $item->unit_price = $line['unit_price'];
                    $item->quantity = (float) $item->quantity + $line['quantity'];
                    $item->status = OrderItem::STATUS_QUEUED;
                    $item->sent_to_kitchen_at ??= now();
                    $item->recalcLine()->save();
                } else {
                    $item = $order->items()->create([
                        'product_id' => $variant->product_id,
                        'product_variant_id' => $variant->id,
                        'name' => $line['name'],
                        'unit_price' => $line['unit_price'],
                        'quantity' => $line['quantity'],
                        'line_total' => $line['unit_price'] * $line['quantity'],
                        'note' => $line['note'],
                        'modifiers_key' => $selection['key'],
                        'status' => OrderItem::STATUS_QUEUED,
                        'sent_to_kitchen_at' => now(),
                    ]);

                    if ($selection['lines']) {
                        $item->modifiers()->createMany($selection['lines']);
                    }
                }

                $added += (int) ceil($line['quantity']);
            }

            $order->status = Order::STATUS_PENDING;
            $order->recalculate()->save();

            $lockedTable->update(['status' => DiningTable::STATUS_OCCUPIED]);

            return [$order, $added];
        });

        ActivityLogger::log(
            'order.qr',
            'Khách gọi '.$addedCount.' món tại '.$table->name.' (đơn '.$order->code.') · '.vnd($order->total),
            [
                'order' => $order,
                'table' => $table,
                'amount' => (float) $order->total,
                'meta' => [
                    'items' => $addedCount,
                    'total' => (float) $order->total,
                    'customer' => $order->customer_name,
                ],
            ],
        );

        BoardBroadcaster::push('order.qr');

        $payload = [
            'ok' => true,
            'order_id' => $order->id,
            'code' => $order->code,
            'table' => $table->name,
            'item_count' => $addedCount,
            'total' => (float) $order->total,
            'total_text' => vnd($order->total),
            'message' => 'Đã gửi '.$addedCount.' món tới quầy. Nhân viên sẽ phục vụ tại bàn.',
        ];

        if ($request->expectsJson()) {
            return response()->json($payload);
        }

        return redirect()
            ->route('dining.menu.show', ['token' => $token])
            ->with('order_sent', $payload);
    }

    /**
     * Kiểm tra đủ nguyên liệu cho cả đơn gửi lên, tính cả các đơn đang mở khác.
     *
     * @param  array<int, array<string, mixed>>  $prepared
     */
    private function assertStockAvailable(array $prepared, ?int $excludeOrderId): void
    {
        $reserved = StockAlertService::reservedMap($excludeOrderId);
        $usage = ['ingredient' => [], 'product' => []];

        foreach ($prepared as $line) {
            /** @var ProductVariant $variant */
            $variant = $line['variant'];
            $need = StockAlertService::requirementsForVariant($variant, (float) $line['quantity']);

            foreach (['ingredient', 'product'] as $type) {
                foreach ($need[$type] as $id => $quantity) {
                    $id = (int) $id;
                    $stock = StockAlertService::stockOf($type, $id);
                    $held = (float) ($reserved[$type][$id] ?? 0) + (float) ($usage[$type][$id] ?? 0);
                    $available = $stock - $held;

                    if ($available + 0.0001 < $quantity) {
                        $itemName = $this->itemName($variant);
                        $ingredientName = StockAlertService::nameOf($type, $id);
                        $unit = StockAlertService::unitOf($type, $id);
                        $left = \App\Modules\Ingredient\Models\Ingredient::formatQuantity(max(0, $available), 4);

                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'items' => 'Món '.$itemName.' tạm hết: '.$ingredientName.' chỉ còn '.$left.' '.$unit.' khả dụng.',
                        ]);
                    }

                    $usage[$type][$id] = ($usage[$type][$id] ?? 0) + $quantity;
                }
            }
        }
    }

    private function resolveTable(string $token): DiningTable
    {
        $table = DiningTable::query()
            ->with('area')
            ->where('qr_token', $token)
            ->first();

        abort_unless($table, 404, 'Mã QR không hợp lệ.');

        return $table;
    }

    private function itemName(ProductVariant $variant): string
    {
        $name = $variant->product?->name ?? 'Món';

        if ($variant->name && ! in_array($variant->name, ['Ly', 'Lon 330ml'], true)) {
            $name .= ' - '.$variant->name;
        }

        return $name;
    }
}
