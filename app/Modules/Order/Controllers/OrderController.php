<?php

namespace App\Modules\Order\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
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

        $order->fill($data)->save();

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

        DB::transaction(function () use ($order, $data) {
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
            StockService::deductForOrder($order);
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
}
