<?php

namespace App\Modules\Order\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Customer\Support\LoyaltyService;
use App\Modules\Order\Models\DiningTable;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Order\Models\ProductVariant;
use App\Modules\Order\Support\BoardBroadcaster;
use App\Modules\Order\Support\ModifierSelection;
use App\Modules\Order\Support\OrderPayload;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Support\PromotionEngine;
use App\Modules\Shift\Models\Shift;
use App\Modules\Stock\Support\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function show(Order $order): JsonResponse
    {
        return response()->json(OrderPayload::make($order));
    }

    public function storeItem(Request $request, Order $order): JsonResponse
    {
        $this->ensureOpen($order);

        $data = $request->validate([
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['nullable', 'numeric', 'min:0.01', 'max:99'],
            'note' => ['nullable', 'string', 'max:300'],
            'modifiers' => ['nullable', 'array'],
            'modifiers.*' => ['integer'],
        ]);

        $variant = ProductVariant::with('product')->findOrFail($data['product_variant_id']);
        $quantity = (float) ($data['quantity'] ?? 1);
        $note = $data['note'] ?? null;
        $selection = ModifierSelection::resolve($variant->product, $data['modifiers'] ?? []);
        $unitPrice = (float) $variant->price + $selection['price'];

        $item = null;

        $item = DB::transaction(function () use ($order, $variant, $quantity, $note, $unitPrice, $selection, &$item) {
            // Khóa đơn để hai request thêm món cùng lúc không sinh ra hai dòng trùng.
            Order::query()->whereKey($order->id)->lockForUpdate()->first();

            $item = $order->items()
                ->where('product_variant_id', $variant->id)
                ->where(function ($query) use ($note) {
                    $note ? $query->where('note', $note) : $query->whereNull('note');
                })
                ->where(function ($query) use ($selection) {
                    $selection['key'] ? $query->where('modifiers_key', $selection['key']) : $query->whereNull('modifiers_key');
                })
                ->first();

            if ($item) {
                $item->quantity = (float) $item->quantity + $quantity;
                $item->unit_price = $unitPrice;
                $item->recalcLine()->save();

                return $item;
            }

            $name = $variant->product?->name ?? 'Sản phẩm';
            if ($variant->name && $variant->name !== 'Ly' && $variant->name !== 'Lon 330ml') {
                $name .= ' - '.$variant->name;
            }

            $item = $order->items()->create([
                'product_id' => $variant->product_id,
                'product_variant_id' => $variant->id,
                'name' => $name,
                'unit_price' => $unitPrice,
                'quantity' => $quantity,
                'line_total' => $unitPrice * $quantity,
                'note' => $note,
                'modifiers_key' => $selection['key'],
            ]);

            if ($selection['lines']) {
                $item->modifiers()->createMany($selection['lines']);
            }

            return $item;
        });

        ActivityLogger::log(
            'order.item.add',
            'Thêm '.$this->qty($quantity).' × '.$item->name.' vào đơn '.$order->code,
            [
                'order' => $order,
                'subject' => $item,
                'amount' => (float) $item->line_total,
                'meta' => [
                    'quantity' => $this->qty($quantity),
                    'unit_price' => (float) $item->unit_price,
                    'note' => $note,
                    'modifiers' => $item->modifiers()->pluck('name')->all(),
                ],
            ],
        );

        return $this->freshPayload($order);
    }

    public function updateItem(Request $request, Order $order, OrderItem $item): JsonResponse
    {
        $this->ensureOpen($order);
        abort_unless($item->order_id === $order->id, 404);

        $before = [
            'quantity' => (float) $item->quantity,
            'unit_price' => (float) $item->unit_price,
            'note' => $item->note,
            'modifiers' => $item->modifiers()->pluck('name')->all(),
        ];

        $data = $request->validate([
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:99'],
            'note' => ['nullable', 'string', 'max:300'],
            'modifiers' => ['nullable', 'array'],
            'modifiers.*' => ['integer'],
        ]);

        if (array_key_exists('quantity', $data) && (float) $data['quantity'] <= 0) {
            $item->delete();

            ActivityLogger::log(
                'order.item.remove',
                'Xóa món '.$item->name.' khỏi đơn '.$order->code.' (số lượng về 0)',
                [
                    'order' => $order,
                    'subject' => $item,
                    'amount' => (float) $before['quantity'] * (float) $before['unit_price'],
                    'meta' => [
                        'quantity_before' => $this->qty($before['quantity']),
                    ],
                ],
            );

            return $this->freshPayload($order);
        }

        if (array_key_exists('modifiers', $data) || array_key_exists('quantity', $data)) {
            if (array_key_exists('modifiers', $data)) {
                $variant = ProductVariant::with('product')->findOrFail($item->product_variant_id);
                $selection = ModifierSelection::resolve($variant->product, $data['modifiers'] ?? []);

                $item->unit_price = (float) $variant->price + $selection['price'];
                $item->modifiers_key = $selection['key'];

                $item->modifiers()->delete();
                if ($selection['lines']) {
                    $item->modifiers()->createMany($selection['lines']);
                }
            }

            if (array_key_exists('quantity', $data)) {
                $item->quantity = (float) $data['quantity'];
            }
        }

        if (array_key_exists('note', $data)) {
            $item->note = $data['note'];
        }

        $item->recalcLine()->save();

        $changes = [];

        if ((float) $item->quantity !== $before['quantity']) {
            $changes[] = 'SL '.$this->qty($before['quantity']).' → '.$this->qty((float) $item->quantity);
        }

        if ((float) $item->unit_price !== $before['unit_price']) {
            $changes[] = 'đơn giá '.vnd($item->unit_price);
        }

        $afterModifiers = $item->modifiers()->pluck('name')->all();
        if ($afterModifiers !== $before['modifiers']) {
            $changes[] = 'topping '.($afterModifiers ? implode(', ', $afterModifiers) : 'bỏ hết');
        }

        if (($item->note ?? null) !== ($before['note'] ?? null)) {
            $changes[] = 'ghi chú "'.($item->note ?: 'trống').'"';
        }

        ActivityLogger::log(
            'order.item.update',
            'Sửa món '.$item->name.' trong đơn '.$order->code.($changes ? ': '.implode('; ', $changes) : ''),
            [
                'order' => $order,
                'subject' => $item,
                'amount' => (float) $item->line_total,
                'meta' => [
                    'quantity_before' => $this->qty($before['quantity']),
                    'quantity_after' => $this->qty((float) $item->quantity),
                    'unit_price' => (float) $item->unit_price,
                    'note' => $item->note,
                    'modifiers' => $afterModifiers,
                ],
            ],
        );

        return $this->freshPayload($order);
    }

    public function destroyItem(Order $order, OrderItem $item): JsonResponse
    {
        $this->ensureOpen($order);
        abort_unless($item->order_id === $order->id, 404);

        $removed = [
            'name' => $item->name,
            'quantity' => (float) $item->quantity,
            'line_total' => (float) $item->line_total,
            'modifiers' => $item->modifiers()->pluck('name')->all(),
        ];

        $item->delete();

        ActivityLogger::log(
            'order.item.remove',
            'Xóa món '.$removed['name'].' khỏi đơn '.$order->code,
            [
                'order' => $order,
                'amount' => $removed['line_total'],
                'meta' => [
                    'quantity' => $this->qty($removed['quantity']),
                    'modifiers' => $removed['modifiers'],
                ],
            ],
        );

        return $this->freshPayload($order);
    }

    public function discount(Request $request, Order $order): JsonResponse
    {
        $this->ensureOpen($order);

        $data = $request->validate([
            'discount_amount' => ['required', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        // Chỉ được giảm trên phần tiền hàng còn lại sau khuyến mãi; recalculate()
        // cũng clamp lại nên kiểm tra quyền phải dựa trên số tiền thực sự áp dụng.
        $remaining = max(0, (float) $order->subtotal - (float) $order->promotion_discount);
        $amount = min((float) $data['discount_amount'], $remaining);

        if ($request->user()->cannot('discount', [$order, $amount])) {
            return response()->json([
                'message' => 'Giảm giá '.vnd($amount).' vượt hạn mức của nhân viên (tối đa '
                    .vnd(config('pos.discount_staff_limit_amount')).' hoặc '
                    .rtrim(rtrim(number_format((float) config('pos.discount_staff_limit_percent'), 2, ',', '.'), '0'), ',')
                    .'% tạm tính). Cần quản lý duyệt.',
            ], 403);
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        $order->discount_amount = $amount;
        $order->recalculate()->save();

        ActivityLogger::log(
            'order.discount',
            'Giảm giá '.vnd($order->discount_amount).' cho đơn '.$order->code
                .($reason !== '' ? ' – lý do: '.$reason : ''),
            [
                'order' => $order,
                'amount' => (float) $order->discount_amount,
                'meta' => [
                    'discount' => (float) $order->discount_amount,
                    'total' => (float) $order->total,
                    'reason' => $reason !== '' ? $reason : null,
                ],
            ],
        );

        return $this->freshPayload($order);
    }

    public function promotions(Order $order, PromotionEngine $engine): JsonResponse
    {
        $this->ensureOpen($order);

        return response()->json([
            'order' => OrderPayload::make($order->fresh(['items', 'table.area'])),
            'promotions' => $engine->options($order),
        ]);
    }

    public function applyPromotion(Request $request, Order $order, PromotionEngine $engine): JsonResponse
    {
        $this->ensureOpen($order);

        $data = $request->validate([
            'promotion_id' => ['required', 'integer', 'exists:promotions,id'],
        ]);

        /** @var Promotion $promotion */
        $promotion = Promotion::with('items')->findOrFail($data['promotion_id']);
        $result = $engine->apply($order, $promotion);

        if (! $result['ok']) {
            return response()->json([
                'message' => 'Không thể áp dụng '.$promotion->code.': '.$result['reason'].'.',
            ], 422);
        }

        ActivityLogger::log(
            'order.promotion.apply',
            'Áp dụng khuyến mãi '.$promotion->code.' ('.$promotion->name.') cho đơn '.$order->code
                .' — giảm '.vnd($result['discount']),
            [
                'order' => $order,
                'subject' => $promotion,
                'amount' => (float) $result['discount'],
                'meta' => [
                    'promotion' => $promotion->code,
                    'discount' => (float) $result['discount'],
                    'total' => (float) $order->total,
                ],
            ],
        );

        BoardBroadcaster::push('order.updated');

        $order = $order->fresh(['items', 'table.area']);

        return response()->json([
            ...OrderPayload::make($order),
            'promotions' => $engine->options($order),
        ]);
    }

    public function removePromotion(Order $order, PromotionEngine $engine): JsonResponse
    {
        $this->ensureOpen($order);

        $code = $order->promotion_code;
        $discount = (float) $order->promotion_discount;

        $engine->clear($order);
        $order->recalculate()->save();

        if ($code) {
            ActivityLogger::log(
                'order.promotion.remove',
                'Bỏ khuyến mãi '.$code.' khỏi đơn '.$order->code.' — hoàn '.vnd($discount),
                [
                    'order' => $order,
                    'amount' => $discount,
                    'meta' => ['promotion' => $code, 'discount' => $discount],
                ],
            );
        }

        BoardBroadcaster::push('order.updated');

        $order = $order->fresh(['items', 'table.area']);

        return response()->json([
            ...OrderPayload::make($order),
            'promotions' => $engine->options($order),
        ]);
    }

    public function updateNote(Request $request, Order $order): JsonResponse
    {
        $this->ensureOpen($order);

        $data = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $before = $order->only(['customer_name', 'customer_phone', 'note']);
        $previousCustomerId = $order->customer_id;

        $order->fill($data);

        // Gắn / tạo khách hàng thân thiết theo SĐT, đồng bộ lại tên hiển thị.
        $loyalty = app(LoyaltyService::class);
        $customer = $order->customer_phone
            ? $loyalty->findOrCreate($order->customer_name, $order->customer_phone)
            : null;

        $order->customer_id = $customer?->id;

        if ($customer && trim((string) $order->customer_name) === '') {
            $order->customer_name = $customer->name;
        }

        // Đổi sang khách khác thì bỏ phần điểm đã chọn cho khách cũ.
        if ($customer?->id !== $previousCustomerId) {
            $order->points_redeemed = 0;
            $order->points_discount = 0;
        }

        $order->recalculate()->save();

        $labels = ['customer_name' => 'tên khách', 'customer_phone' => 'SĐT', 'note' => 'ghi chú'];
        $changes = [];
        foreach ($labels as $field => $label) {
            if ((string) ($before[$field] ?? '') !== (string) ($order->{$field} ?? '')) {
                $changes[] = $label;
            }
        }

        ActivityLogger::log(
            'order.note',
            'Cập nhật '.($changes ? implode(', ', $changes) : 'thông tin khách').' của đơn '.$order->code,
            [
                'order' => $order,
                'meta' => [
                    'note' => $order->note,
                    'customer' => $order->customer_name,
                    'phone' => $order->customer_phone,
                ],
            ],
        );

        return $this->freshPayload($order);
    }

    /** Áp / bỏ điểm thân thiết cho đơn đang mở. */
    public function applyPoints(Request $request, Order $order): JsonResponse
    {
        $this->ensureOpen($order);

        $data = $request->validate([
            'points' => ['required', 'integer', 'min:0'],
        ]);

        $order = DB::transaction(function () use ($order, $data) {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            app(LoyaltyService::class)->applyPoints($locked, (int) $data['points']);

            return $locked;
        });

        ActivityLogger::log(
            'order.points',
            ((int) $order->points_redeemed > 0
                ? 'Dùng '.(int) $order->points_redeemed.' điểm'
                : 'Bỏ dùng điểm').' cho đơn '.$order->code,
            [
                'order' => $order,
                'amount' => (float) $order->points_discount,
                'meta' => [
                    'points' => (int) $order->points_redeemed,
                    'points_discount' => (float) $order->points_discount,
                ],
            ],
        );

        return $this->freshPayload($order);
    }

    public function transferTable(Request $request, Order $order): JsonResponse
    {
        $this->ensureOpen($order);

        if ($order->type !== Order::TYPE_DINE_IN) {
            return response()->json(['message' => 'Chỉ đơn tại bàn mới có thể chuyển bàn.'], 422);
        }

        $data = $request->validate([
            'dining_table_id' => ['required', 'integer', 'exists:dining_tables,id'],
        ]);

        if ((int) $order->dining_table_id === (int) $data['dining_table_id']) {
            return response()->json(['message' => 'Đơn đang ở bàn này rồi.'], 422);
        }

        $result = DB::transaction(function () use ($order, $data) {
            /** @var DiningTable $target */
            $target = DiningTable::query()->lockForUpdate()->findOrFail($data['dining_table_id']);

            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            abort_unless($order->isOpen(), 423, 'Đơn đã kết thúc.');

            $blockingOrder = Order::query()
                ->where('dining_table_id', $target->id)
                ->whereKeyNot($order->id)
                ->open()
                ->latest('id')
                ->first();

            if ($blockingOrder) {
                abort(422, "{$target->name} đang có đơn {$blockingOrder->code}. Vui lòng thanh toán hoặc gộp đơn trước.");
            }

            if ($target->status === 'reserved') {
                abort(422, "{$target->name} đang được đặt trước. Vui lòng đổi trạng thái bàn trước khi chuyển.");
            }

            $fromId = $order->dining_table_id;
            $fromTable = $fromId ? DiningTable::query()->find($fromId) : null;

            $order->dining_table_id = $target->id;
            $order->save();

            $target->update(['status' => 'occupied']);

            if ($fromId) {
                $stillOpen = Order::query()
                    ->where('dining_table_id', $fromId)
                    ->whereKeyNot($order->id)
                    ->open()
                    ->exists();

                if (! $stillOpen) {
                    DiningTable::query()->whereKey($fromId)->update(['status' => 'available']);
                }
            }

            DB::table('order_table_transfers')->insert([
                'order_id' => $order->id,
                'from_table_id' => $fromId,
                'to_table_id' => $target->id,
                'moved_by' => auth()->id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [$order->fresh(['items', 'table.area']), $fromTable, $target];
        });

        [$transferred, $fromTable, $target] = $result;

        ActivityLogger::log(
            'order.transfer',
            'Chuyển đơn '.$transferred->code.' từ '.($fromTable?->name ?? 'đơn').' sang '.$target->name,
            [
                'order' => $transferred,
                'table' => $target,
                'meta' => [
                    'from' => $fromTable?->name,
                    'to' => $target->name,
                ],
            ],
        );

        BoardBroadcaster::push('order.transferred');

        return response()->json([
            'order' => OrderPayload::make($transferred),
            'from' => $fromTable ? [
                'id' => $fromTable->id,
                'code' => $fromTable->table_code,
                'name' => $fromTable->name,
            ] : null,
            'to' => [
                'id' => $target->id,
                'code' => $target->table_code,
                'name' => $target->name,
            ],
            'message' => 'Đã chuyển '.($fromTable?->name ?? 'đơn').' sang '.$target->name.'.',
        ]);
    }

    public function confirm(Order $order): JsonResponse
    {
        $this->ensureOpen($order);

        if (! $order->items()->exists()) {
            return response()->json(['message' => 'Đơn chưa có món nào.'], 422);
        }

        $unsent = $order->items()->whereNull('sent_to_kitchen_at')->get();

        DB::transaction(function () use ($order, $unsent) {
            foreach ($unsent as $item) {
                $item->forceFill([
                    'status' => OrderItem::STATUS_QUEUED,
                    'sent_to_kitchen_at' => now(),
                ])->save();
            }

            $order->update(['status' => Order::STATUS_PENDING]);
        });

        ActivityLogger::log(
            'order.confirm',
            'Gửi '.$unsent->count().' món của đơn '.$order->code.' xuống bếp',
            [
                'order' => $order,
                'meta' => ['sent_count' => $unsent->count()],
            ],
        );

        BoardBroadcaster::push('order.confirmed');

        return response()->json([
            ...OrderPayload::make($order->fresh(['items.modifiers', 'table.area'])),
            'sent_count' => $unsent->count(),
            'kitchen_ticket' => route('order.kitchen.ticket', ['order' => $order, 'auto' => 1]),
            'labels' => route('order.labels', ['order' => $order, 'auto' => 1]),
        ]);
    }

    public function checkout(Request $request, Order $order): JsonResponse
    {
        $this->ensureOpen($order);

        if (! $order->items()->exists()) {
            return response()->json(['message' => 'Đơn chưa có món nào.'], 422);
        }

        $data = $request->validate([
            'payment_method' => ['required', 'in:cash,transfer'],
            'paid_amount' => ['required', 'numeric', 'min:0'],
        ]);

        // Chưa xác định được ca thì không cho thu tiền: doanh thu (nhất là tiền mặt)
        // sẽ rơi vào khoảng không, làm lệch đối soát cuối ngày.
        $this->ensureShiftForCheckout($order);

        // Kiểm tra tiền khách đưa được thực hiện trong transaction, sau khi
        // đã tính lại tổng tiền và khuyến mãi.

        $stockAlerts = [];

        DB::transaction(function () use ($order, $data, &$stockAlerts) {
            // Khóa đơn và tính lại từ dòng món trước khi thu tiền: nếu một request
            // trước đó lỗi giữa chừng, tổng tiền có thể còn cũ.
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            // Đồng bộ khuyến mãi theo đơn hiện tại, rồi ghi nhận lượt dùng.
            $engine = app(PromotionEngine::class);
            $notice = $engine->sync($order, false);

            if ($notice) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'promotion' => $notice.' Vui lòng kiểm tra lại trước khi thanh toán.',
                ]);
            }

            $order->recalculate();
            $engine->consume($order);
            $order->recalculate()->save();

            // Kiểm tra lại trong transaction (dòng đơn đã khóa) phòng trường hợp ca
            // vừa bị đóng ở request khác trong lúc chờ.
            $shift = $this->ensureShiftForCheckout($order);

            $total = (float) $order->total;

            if ($data['payment_method'] === 'cash' && (float) $data['paid_amount'] < $total) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'paid_amount' => 'Tiền khách đưa chưa đủ (cần '.vnd($total).').',
                ]);
            }
            $paid = $data['payment_method'] === 'transfer' ? $total : (float) $data['paid_amount'];

            $order->fill([
                'status' => Order::STATUS_COMPLETED,
                'payment_method' => $data['payment_method'],
                'paid_amount' => $paid,
                'change_amount' => max(0, $paid - $total),
                'shift_id' => $shift->id,
                'checked_out_at' => now(),
            ])->save();

            $order->items()
                ->whereNull('served_at')
                ->update(['status' => OrderItem::STATUS_SERVED, 'served_at' => now()]);

            $this->releaseTable($order);

            // Trừ kho: direct trừ sản phẩm, recipe trừ nguyên liệu theo công thức.
            // Không chặn thanh toán khi thiếu tồn — chỉ ghi nhật ký để cảnh báo.
            $stockAlerts = StockService::deductForOrder($order);

            // Chốt điểm thân thiết: trừ điểm đã dùng, cộng điểm của đơn này,
            // cập nhật tổng chi tiêu và hạng thành viên.
            app(LoyaltyService::class)->settle($order);
        });

        // Đồng bộ lại instance bên ngoài với dữ liệu vừa ghi trong transaction.
        $order->refresh();

        ActivityLogger::log(
            'order.checkout',
            'Thu tiền đơn '.$order->code.': '.vnd($order->total)
                .' ('.($data['payment_method'] === 'cash' ? 'tiền mặt' : 'chuyển khoản').')',
            [
                'order' => $order,
                'amount' => (float) $order->total,
                'meta' => [
                    'payment_method' => $data['payment_method'] === 'cash' ? 'Tiền mặt' : 'Chuyển khoản',
                    'total' => (float) $order->total,
                    'paid' => (float) $order->paid_amount,
                    'change' => (float) $order->change_amount,
                ],
            ],
        );

        BoardBroadcaster::push('order.checked_out');

        return response()->json([
            'order' => OrderPayload::make($order->fresh(['items', 'table.area'])),
            'change_amount' => (float) $order->change_amount,
            'change_text' => vnd($order->change_amount),
            'receipt' => route('order.receipt', ['order' => $order, 'auto' => 1]),
            'redirect' => route('order.pos'),
            'stock_warning' => $this->stockWarningText($stockAlerts),
        ]);
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        $this->ensureOpen($order);

        if ($request->user()->cannot('cancelOrder', $order)) {
            return response()->json([
                'message' => 'Đơn đã có món nên chỉ quản lý mới được hủy. Nhờ quản lý hủy đơn '.$order->code.'.',
            ], 403);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:200'],
        ]);

        $reason = trim($data['reason']);
        $itemCount = $order->items()->count();

        // Khóa đơn và tính lại tổng từ dòng món trước khi hủy: tổng ghi vào nhật ký
        // phải khớp món thực tế, kể cả khi request trước đó lỗi giữa chừng.
        $total = DB::transaction(function () use ($order) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $locked->recalculate()->save();
            $locked->update(['status' => Order::STATUS_CANCELLED]);
            $this->releaseTable($locked);

            return (float) $locked->total;
        });

        ActivityLogger::log(
            'order.cancel',
            'Hủy đơn '.$order->code.' ('.$itemCount.' món, tổng '.vnd($total).') – lý do: '.$reason,
            [
                'order' => $order,
                'amount' => $total,
                'meta' => ['items' => $itemCount, 'reason' => $reason],
            ],
        );

        BoardBroadcaster::push('order.cancelled');

        return response()->json([
            'order' => OrderPayload::make($order->fresh('items')),
            'redirect' => route('order.pos'),
        ]);
    }

    /**
     * Tách một phần món (hoặc cả dòng) sang đơn mới ở bàn khác / mang về.
     *
     * Đơn gốc giữ nguyên các món còn lại; đơn mới được tạo với cùng ca, cùng
     * nguồn khách và ghi nhớ đơn gốc qua split_from_order_id. Không cho tách
     * toàn bộ đơn vì thao tác đó là "chuyển bàn" và sẽ để lại đơn rỗng.
     */
    public function split(Request $request, Order $order): JsonResponse
    {
        $this->ensureOpen($order);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'target_mode' => ['required', 'in:table,takeaway'],
            'dining_table_id' => ['nullable', 'integer', 'exists:dining_tables,id'],
            'channel' => ['nullable', 'string', 'in:'.implode(',', Order::TAKEAWAY_CHANNELS)],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        [$source, $target, $movedLines, $movedTotal] = DB::transaction(function () use ($order, $data) {
            // Khoá bàn đích trước rồi mới khoá đơn — cùng thứ tự với transferTable()
            // nên hai thao tác chạy song song không tạo vòng khoá chéo.
            $targetTable = null;

            if ($data['target_mode'] === 'table' && ! empty($data['dining_table_id'])) {
                $targetTable = DiningTable::query()->lockForUpdate()->findOrFail($data['dining_table_id']);
            }

            $source = Order::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($source->isOpen(), 423, 'Đơn đã kết thúc.');

            if ($data['target_mode'] === 'table') {
                if (! $targetTable) {
                    abort(422, 'Vui lòng chọn bàn cần tách tới.');
                }

                if ((int) $targetTable->id === (int) $source->dining_table_id) {
                    abort(422, 'Bàn đích phải khác bàn hiện tại.');
                }

                if (! $targetTable->is_active) {
                    abort(422, "{$targetTable->name} đang tạm ẩn, không thể tách tới.");
                }

                $blocking = Order::query()
                    ->where('dining_table_id', $targetTable->id)
                    ->open()
                    ->latest('id')
                    ->first();

                if ($blocking) {
                    abort(422, "{$targetTable->name} đang có đơn {$blocking->code}. Chọn bàn khác hoặc gộp đơn.");
                }

                if ($targetTable->status === 'reserved') {
                    abort(422, "{$targetTable->name} đang được đặt trước. Đổi trạng thái bàn trước khi tách.");
                }
            }

            $requested = collect($data['items'])->keyBy(fn ($row) => (int) $row['id']);
            $items = $source->items()->whereIn('id', $requested->keys()->all())->lockForUpdate()->get();

            if ($items->count() !== $requested->count()) {
                abort(422, 'Có món không thuộc đơn này. Tải lại trang rồi thử lại.');
            }

            $movingTotalQty = 0.0;
            $orderQty = (float) $source->items()->sum('quantity');
            $plan = [];

            foreach ($items as $item) {
                $qty = min((float) $requested[$item->id]['quantity'], (float) $item->quantity);

                if ($qty <= 0) {
                    abort(422, 'Số lượng tách không hợp lệ.');
                }

                $movingTotalQty += $qty;
                $plan[] = ['item' => $item, 'qty' => $qty];
            }

            if ($orderQty - $movingTotalQty < 0.001) {
                abort(422, 'Không thể tách toàn bộ đơn. Hãy chuyển bàn hoặc gộp đơn thay vì tách.');
            }

            $inheritedChannel = $data['target_mode'] === 'table'
                ? Order::CHANNEL_DINE_IN
                : ($data['channel'] ?? ($source->isTakeaway() ? $source->channel : Order::CHANNEL_TAKEAWAY));

            $sent = $plan && collect($plan)->contains(fn ($row) => $row['item']->sent_to_kitchen_at !== null);

            $target = Order::createWithCode([
                'type' => $data['target_mode'] === 'table' ? Order::TYPE_DINE_IN : Order::TYPE_TAKEAWAY,
                'source' => $source->source ?? Order::SOURCE_POS,
                'channel' => $inheritedChannel,
                'channel_type' => Order::channelGroup($inheritedChannel),
                'dining_table_id' => $targetTable?->id,
                'status' => $sent ? Order::STATUS_PENDING : Order::STATUS_DRAFT,
                'customer_id' => (filled($data['customer_name'] ?? null) || filled($data['customer_phone'] ?? null))
                    ? null
                    : $source->customer_id,
                'customer_name' => $data['customer_name'] ?? $source->customer_name,
                'customer_phone' => $data['customer_phone'] ?? $source->customer_phone,
                'note' => $data['note'] ?? null,
                'created_by' => auth()->id(),
                'shift_id' => $source->shift_id ?: $this->shiftForCheckout($source)?->id,
                'split_from_order_id' => $source->id,
            ]);

            $targetTable?->update(['status' => 'occupied']);

            $movedLines = [];
            $movedTotal = 0.0;

            foreach ($plan as $row) {
                /** @var OrderItem $item */
                $item = $row['item'];
                $qty = $row['qty'];
                $lineTotal = round((float) $item->unit_price * $qty, 2);

                $movedTotal += $lineTotal;
                $movedLines[] = [
                    'name' => $item->name,
                    'quantity' => $qty,
                    'unit_price' => (float) $item->unit_price,
                    'line_total' => $lineTotal,
                    'modifiers' => $item->modifiers()->pluck('name')->all(),
                ];

                // Tách trọn dòng: chuyển nguyên dòng (giữ topping, trạng thái bếp).
                if ($qty >= (float) $item->quantity - 0.001) {
                    $item->order_id = $target->id;
                    $item->save();

                    continue;
                }

                // Tách một phần: giảm dòng gốc rồi nhân bản sang đơn mới.
                $item->quantity = (float) $item->quantity - $qty;
                $item->recalcLine()->save();

                $clone = $item->replicate();
                $clone->order_id = $target->id;
                $clone->quantity = $qty;
                $clone->line_total = $lineTotal;
                $clone->save();

                $item->modifiers->each(function ($modifier) use ($clone) {
                    $clone->modifiers()->create([
                        'modifier_id' => $modifier->modifier_id,
                        'group_name' => $modifier->group_name,
                        'name' => $modifier->name,
                        'price' => $modifier->price,
                    ]);
                });
            }

            foreach ([$source, $target] as $orderToSync) {
                app(PromotionEngine::class)->sync($orderToSync, false);
                $orderToSync->recalculate()->save();
            }

            DB::table('order_operations')->insert([
                'type' => 'split',
                'order_id' => $source->id,
                'related_order_id' => $target->id,
                'moved_total' => $movedTotal,
                'items' => json_encode($movedLines, JSON_UNESCAPED_UNICODE),
                'reason' => null,
                'performed_by' => auth()->id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [$source, $target, $movedLines, $movedTotal];
        });

        $destination = $target->table?->name ?? $target->channel_label;

        ActivityLogger::log(
            'order.split',
            'Tách '.count($movedLines).' món ('.vnd($movedTotal).') từ đơn '.$source->code
                .' sang đơn '.$target->code.' – '.$destination,
            [
                'order' => $source,
                'subject' => $target,
                'amount' => $movedTotal,
                'meta' => [
                    'target' => $target->code,
                    'destination' => $destination,
                    'items' => $movedLines,
                ],
            ],
        );

        BoardBroadcaster::push('order.split');

        $source = $source->fresh(['items', 'table.area']);
        $target = $target->fresh(['items', 'table.area']);

        return response()->json([
            'order' => OrderPayload::make($source),
            'target' => OrderPayload::make($target),
            'target_url' => route('order.edit', $target),
            'target_kitchen_ticket_url' => route('order.kitchen.ticket', ['order' => $target, 'auto' => 1]),
            'moved_total' => $movedTotal,
            'moved_total_text' => vnd($movedTotal),
            'moved_count' => count($movedLines),
            'message' => 'Đã tách '.count($movedLines).' món sang '.$target->code.'.',
        ]);
    }

    /**
     * Gộp toàn bộ món của một đơn đang mở khác vào đơn hiện tại.
     *
     * Đơn nguồn chuyển sang trạng thái "merged" (không tính doanh thu, không
     * tính là đơn hủy), bàn của đơn nguồn được trả trống. Đơn đích nhận món,
     * giữ nguyên mã đơn và khách của đơn đích.
     */
    public function merge(Request $request, Order $order): JsonResponse
    {
        $this->ensureOpen($order);

        $data = $request->validate([
            'source_order_id' => ['required', 'integer', 'exists:orders,id'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        [$target, $source, $movedLines, $movedTotal] = DB::transaction(function () use ($order, $data) {
            $ids = [(int) $order->id, (int) $data['source_order_id']];
            sort($ids);

            // Khoá cả hai đơn theo thứ tự id để hai chiều gộp đồng thời không deadlock.
            $locked = Order::query()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $target = $locked->get((int) $order->id);
            $source = $locked->get((int) $data['source_order_id']);

            if (! $target || ! $source) {
                abort(404);
            }

            if ((int) $target->id === (int) $source->id) {
                abort(422, 'Không thể gộp đơn vào chính nó.');
            }

            abort_unless($target->isOpen(), 423, 'Đơn hiện tại đã kết thúc.');
            abort_unless($source->isOpen(), 423, 'Đơn cần gộp đã kết thúc. Tải lại trang để cập nhật.');

            if ($target->isTakeaway() && ! $source->isTakeaway()) {
                abort(422, 'Đơn mang về không thể gộp đơn tại bàn. Mở đơn tại bàn đích rồi gộp lại.');
            }

            $items = $source->items()->lockForUpdate()->get();

            if ($items->isEmpty()) {
                abort(422, 'Đơn '.$source->code.' chưa có món nào để gộp.');
            }

            // Ảnh chụp trước khi gộp: cần cho "Hoàn tác gộp" khôi phục đúng trạng
            // thái, khuyến mãi và bàn của đơn nguồn.
            $snapshot = [
                'previous_status' => $source->status,
                'dining_table_id' => $source->dining_table_id,
                'promotion' => $source->promotion_id ? [
                    'id' => $source->promotion_id,
                    'code' => $source->promotion_code,
                    'name' => $source->promotion_name,
                    'discount' => (float) $source->promotion_discount,
                ] : null,
            ];

            $movedLines = [];
            $movedTotal = 0.0;

            foreach ($items as $item) {
                $movedTotal += (float) $item->line_total;
                $movedLines[] = [
                    'item_id' => $item->id,
                    'name' => $item->name,
                    'quantity' => (float) $item->quantity,
                    'line_total' => (float) $item->line_total,
                ];

                // OrderItemModifier gắn theo order_item_id nên đổi order_id là đủ.
                $item->order_id = $target->id;
                $item->save();
            }

            // Đơn đích còn trống thông tin khách thì nhận từ đơn nguồn.
            foreach (['customer_name', 'customer_phone', 'note'] as $field) {
                if (blank($target->{$field}) && filled($source->{$field})) {
                    $target->{$field} = $source->{$field};
                }
            }

            if (! $target->customer_id && $source->customer_id) {
                $target->customer_id = $source->customer_id;
            }

            $target->save();

            app(PromotionEngine::class)->sync($target, false);
            $target->recalculate()->save();

            // Đóng đơn nguồn: xoá khuyến mãi/giảm giá, tổng về 0 (không còn món).
            app(PromotionEngine::class)->clear($source);
            $source->recalculate();
            $source->status = Order::STATUS_MERGED;
            $source->merged_into_order_id = $target->id;
            $source->save();

            $this->releaseTable($source);

            DB::table('order_operations')->insert([
                'type' => 'merge',
                'order_id' => $target->id,
                'related_order_id' => $source->id,
                'moved_total' => $movedTotal,
                'items' => json_encode($movedLines, JSON_UNESCAPED_UNICODE),
                'meta' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                'reason' => $data['reason'] ?? null,
                'performed_by' => auth()->id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [$target, $source, $movedLines, $movedTotal];
        });

        ActivityLogger::log(
            'order.merge',
            'Gộp đơn '.$source->code.' vào '.$target->code.' ('.count($movedLines).' món, '.vnd($movedTotal).')',
            [
                'order' => $target,
                'subject' => $source,
                'amount' => $movedTotal,
                'meta' => [
                    'source' => $source->code,
                    'items' => $movedLines,
                    'reason' => $data['reason'] ?? null,
                ],
            ],
        );

        BoardBroadcaster::push('order.merged');

        $sourceTable = $source->table;

        return response()->json([
            'order' => OrderPayload::make($target->fresh(['items', 'table.area'])),
            'source' => [
                'id' => $source->id,
                'code' => $source->code,
                'status' => $source->status,
                'status_label' => $source->status_label,
                'total' => (float) $source->total,
                'total_text' => vnd($source->total),
            ],
            'released_table' => $sourceTable ? [
                'id' => $sourceTable->id,
                'name' => $sourceTable->name,
                'status' => 'available',
            ] : null,
            'moved_total' => $movedTotal,
            'moved_total_text' => vnd($movedTotal),
            'moved_count' => count($movedLines),
            'message' => 'Đã gộp '.count($movedLines).' món từ '.$source->code.' vào '.$target->code.'.',
        ]);
    }

    /**
     * Hoàn tác lần gộp gần nhất vào đơn này (trong vòng 10 phút).
     *
     * Đảo lại order_operations: trả các dòng món đã chuyển về đơn nguồn, mở lại
     * đơn nguồn với trạng thái/khuyến mãi/bàn đã chụp lúc gộp. Mọi thay đổi món
     * phát sinh trên đơn đích sau khi gộp vẫn được giữ nguyên.
     */
    public function undoMerge(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'operation_id' => ['nullable', 'integer'],
        ]);

        $windowMinutes = 10;

        [$target, $source, $restoredLines] = DB::transaction(function () use ($order, $data, $windowMinutes) {
            $operationQuery = DB::table('order_operations')
                ->where('type', 'merge')
                ->where('order_id', $order->id);

            if (! empty($data['operation_id'])) {
                $operationQuery->where('id', (int) $data['operation_id']);
            }

            $operation = $operationQuery->orderByDesc('id')->first();

            if (! $operation) {
                abort(422, 'Không tìm thấy lần gộp nào để hoàn tác.');
            }

            $performedAt = \Illuminate\Support\Carbon::parse($operation->created_at);

            if (abs(now()->diffInMinutes($performedAt)) > $windowMinutes) {
                abort(422, 'Chỉ hoàn tác gộp trong '.$windowMinutes.' phút. Liên hệ quản lý nếu cần xử lý tay.');
            }

            $ids = [(int) $order->id, (int) $operation->related_order_id];
            sort($ids);

            $locked = Order::query()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $target = $locked->get((int) $order->id);
            $source = $locked->get((int) $operation->related_order_id);

            if (! $target || ! $source) {
                abort(404);
            }

            abort_unless($target->isOpen(), 423, 'Đơn đích đã kết thúc, không thể hoàn tác gộp.');

            if ($source->status !== Order::STATUS_MERGED || (int) $source->merged_into_order_id !== (int) $target->id) {
                abort(422, 'Đơn nguồn không còn ở trạng thái đã gộp vào đơn này.');
            }

            $meta = $operation->meta ? json_decode($operation->meta, true) : [];
            $itemIds = collect(json_decode($operation->items ?: '[]', true))
                ->pluck('item_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->all();

            if (! $itemIds) {
                abort(422, 'Dữ liệu lần gộp không có món để trả lại.');
            }

            $items = OrderItem::query()
                ->whereIn('id', $itemIds)
                ->where('order_id', $target->id)
                ->lockForUpdate()
                ->get();

            if ($items->count() !== count($itemIds)) {
                abort(422, 'Một số món đã bị đổi/xóa sau khi gộp. Không thể hoàn tác an toàn.');
            }

            $restoredLines = [];

            foreach ($items as $item) {
                $restoredLines[] = [
                    'name' => $item->name,
                    'quantity' => (float) $item->quantity,
                    'line_total' => (float) $item->line_total,
                ];

                $item->order_id = $source->id;
                $item->save();
            }

            // Mở lại đơn nguồn với trạng thái đã chụp lúc gộp.
            $previousStatus = $meta['previous_status'] ?? null;
            $source->status = in_array($previousStatus, Order::OPEN_STATUSES, true)
                ? $previousStatus
                : Order::STATUS_DRAFT;
            $source->merged_into_order_id = null;

            $promotion = $meta['promotion'] ?? null;
            if (is_array($promotion) && ! empty($promotion['id'])) {
                $source->promotion_id = $promotion['id'];
                $source->promotion_code = $promotion['code'] ?? null;
                $source->promotion_name = $promotion['name'] ?? null;
            }

            $source->save();

            app(PromotionEngine::class)->sync($source, false);
            $source->recalculate()->save();

            app(PromotionEngine::class)->sync($target, false);
            $target->recalculate()->save();

            // Bàn của đơn nguồn: bật lại "có khách" nếu chưa bị đơn khác chiếm.
            $tableId = $meta['dining_table_id'] ?? $source->dining_table_id;
            if ($tableId) {
                $occupied = Order::query()
                    ->where('dining_table_id', $tableId)
                    ->whereKeyNot($source->id)
                    ->open()
                    ->exists();

                if (! $occupied) {
                    DiningTable::query()->whereKey($tableId)->update(['status' => 'occupied']);
                }
            }

            DB::table('order_operations')->insert([
                'type' => 'unmerge',
                'order_id' => $target->id,
                'related_order_id' => $source->id,
                'moved_total' => (float) $operation->moved_total,
                'items' => json_encode($restoredLines, JSON_UNESCAPED_UNICODE),
                'meta' => json_encode(['reverted_operation_id' => $operation->id], JSON_UNESCAPED_UNICODE),
                'reason' => 'Hoàn tác gộp',
                'performed_by' => auth()->id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [$target, $source, $restoredLines];
        });

        ActivityLogger::log(
            'order.merge_undo',
            'Hoàn tác gộp '.count($restoredLines).' món từ '.$target->code.' về '.$source->code,
            [
                'order' => $target,
                'subject' => $source,
                'meta' => ['items' => $restoredLines],
            ],
        );

        BoardBroadcaster::push('order.merge_undo');

        return response()->json([
            'order' => OrderPayload::make($target->fresh(['items', 'table.area'])),
            'source' => OrderPayload::make($source->fresh(['items', 'table.area'])),
            'source_url' => route('order.edit', $source),
            'restored_count' => count($restoredLines),
            'message' => 'Đã hoàn tác gộp: trả '.count($restoredLines).' món về '.$source->code.'.',
        ]);
    }

    private function qty(float $value): string
    {
        if (abs($value - round($value)) < 0.001) {
            return (string) (int) round($value);
        }

        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }

    private function freshPayload(Order $order): JsonResponse
    {
        $notice = app(PromotionEngine::class)->sync($order);

        $order->recalculate()->save();

        BoardBroadcaster::push('order.updated');

        $payload = OrderPayload::make($order->fresh(['items', 'table.area']));

        if ($notice) {
            $payload['promotion_notice'] = $notice;
        }

        return response()->json($payload);
    }

    private function ensureOpen(Order $order): void
    {
        abort_unless($order->isOpen(), 423, 'Đơn đã kết thúc.');
    }

    /**
     * Ca dùng để ghi nhận doanh thu: ưu tiên ca đang mở mà đơn đã thuộc về,
     * sau đó tới ca đang mở của người thu tiền.
     */
    private function shiftForCheckout(Order $order): ?Shift
    {
        $orderShift = $order->shift_id
            ? Shift::query()->find($order->shift_id)
            : null;

        if ($orderShift && $orderShift->isOpen()) {
            return $orderShift;
        }

        return Shift::activeFor(auth()->id());
    }

    /** Bắt buộc phải xác định được ca đang mở trước khi thu tiền. */
    private function ensureShiftForCheckout(Order $order): Shift
    {
        $shift = $this->shiftForCheckout($order);

        if (! $shift) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'shift' => 'Bạn chưa mở ca làm việc. Hãy mở ca trước khi thu tiền để doanh thu được ghi nhận và đối soát đúng ca.',
            ]);
        }

        return $shift;
    }

    private function releaseTable(Order $order): void
    {
        if (! $order->dining_table_id) {
            return;
        }

        $stillOpen = Order::query()
            ->where('dining_table_id', $order->dining_table_id)
            ->whereKeyNot($order->id)
            ->open()
            ->exists();

        if (! $stillOpen) {
            $order->table?->update(['status' => 'available']);
        }
    }

    /**
     * Câu cảnh báo trả về cho quầy sau khi trừ kho: chỉ nêu các mặt hàng vừa
     * chạm ngưỡng hoặc hết hàng, tối đa 3 dòng để toast không bị quá dài.
     *
     * @param  array<int, array{label: string, unit: string, state: string, before: float, after: float}>  $alerts
     */
    private function stockWarningText(array $alerts): ?string
    {
        if ($alerts === []) {
            return null;
        }

        $parts = [];

        foreach (array_slice($alerts, 0, 3) as $alert) {
            $quantity = \App\Modules\Ingredient\Models\Ingredient::formatQuantity($alert['after'], 4);
            $parts[] = $alert['label'].' ('.($alert['state'] === 'out' ? 'hết' : 'còn '.$quantity.' '.$alert['unit']).')';
        }

        $more = count($alerts) > 3 ? ' và '.(count($alerts) - 3).' mặt hàng khác' : '';

        return 'Đã trừ kho. Cần nhập thêm: '.implode(', ', $parts).$more.'.';
    }
}
