<?php

namespace App\Modules\Order\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Order\Models\DiningArea;
use App\Modules\Order\Models\DiningTable;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\ProductCategory;
use App\Modules\Order\Support\BoardBroadcaster;
use App\Modules\Order\Support\BoardState;
use App\Modules\Order\Support\CatalogHealth;
use App\Modules\Order\Support\OrderPayload;
use App\Modules\Order\Support\VietQr;
use App\Modules\Shift\Models\Shift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PosController extends Controller
{
    /** Tra ve CSRF token moi cho hang doi offline truoc khi gui lai thao tac. */
    public function csrfToken(Request $request): JsonResponse
    {
        return response()->json([
            'token' => csrf_token(),
            'user' => $request->user()?->id,
        ]);
    }

    public function index(): View
    {
        $areas = BoardState::areas();
        $board = BoardState::make();

        return view('order::pos.index', [
            'areas' => $areas,
            'tables' => $board['tables'],
            'takeaways' => $board['takeaways'],
            'stats' => $board['stats'],
            'serverTime' => now()->toIso8601String(),
            'activeShift' => Shift::activeFor(auth()->id()),
            'takeawayChannels' => Order::channels(Order::TAKEAWAY_CHANNELS),
            'stockAlerts' => \App\Modules\Stock\Support\StockAlertService::counts(),
            'catalogHealth' => CatalogHealth::check(),
        ]);
    }

    public function openTable(DiningTable $table): RedirectResponse
    {
        abort_unless($table->is_active, 404, 'Bàn này đang tạm ẩn, không thể mở đơn.');

        // Khóa dòng bàn: hai quầy bấm cùng lúc không thể tạo ra hai đơn cho cùng một bàn.
        [$order, $created] = DB::transaction(function () use ($table) {
            $locked = DiningTable::query()->lockForUpdate()->findOrFail($table->id);

            $existing = Order::query()
                ->where('dining_table_id', $locked->id)
                ->open()
                ->latest('id')
                ->first();

            if ($existing) {
                return [$existing, false];
            }

            try {
                $order = Order::createWithCode([
                    'type' => Order::TYPE_DINE_IN,
                    'source' => Order::SOURCE_POS,
                    'channel' => Order::CHANNEL_DINE_IN,
                    'channel_type' => Order::CHANNEL_TYPE_OFFLINE,
                    'dining_table_id' => $locked->id,
                    'status' => Order::STATUS_DRAFT,
                    'created_by' => auth()->id(),
                    'shift_id' => Shift::activeFor(auth()->id())?->id,
                ]);
            } catch (QueryException $e) {
                // Backstop: unique index orders_open_table_unique chặn đơn mở thứ hai.
                // Nếu một luồng khác vừa tạo đơn trước, dùng lại đơn đó thay vì báo lỗi.
                if (! Order::isDuplicateOpenTable($e)) {
                    throw $e;
                }

                $existing = Order::query()
                    ->where('dining_table_id', $locked->id)
                    ->open()
                    ->latest('id')
                    ->lockForUpdate() // đọc bản mới nhất, bỏ qua snapshot REPEATABLE READ
                    ->first();

                if (! $existing) {
                    throw $e;
                }

                return [$existing, false];
            }

            $locked->update(['status' => 'occupied']);

            return [$order, true];
        });

        if (! $created) {
            return redirect()
                ->route('order.edit', $order)
                ->with('info', "Bàn {$table->name} đang có đơn {$order->code}.");
        }

        ActivityLogger::log(
            'order.create',
            'Mở '.$table->name.' – tạo đơn '.$order->code,
            ['order' => $order, 'table' => $table],
        );

        BoardBroadcaster::push('table.opened');

        return redirect()->route('order.edit', $order);
    }

    public function storeTakeaway(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['nullable', 'string', 'in:'.implode(',', Order::TAKEAWAY_CHANNELS)],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        // Không chọn kênh = khách ghé mua tại quầy (offline), giữ thao tác 2 bước cũ.
        $channel = $data['channel'] ?? Order::CHANNEL_TAKEAWAY;

        $order = Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'source' => Order::SOURCE_POS,
            'channel' => $channel,
            'channel_type' => Order::channelGroup($channel),
            'status' => Order::STATUS_DRAFT,
            'customer_name' => $data['customer_name'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'note' => $data['note'] ?? null,
            'created_by' => auth()->id(),
            'shift_id' => Shift::activeFor(auth()->id())?->id,
        ]);

        // Tạo / gắn hồ sơ khách hàng thân thiết nếu có SĐT.
        if ($order->customer_phone) {
            $customer = app(\App\Modules\Customer\Support\LoyaltyService::class)
                ->findOrCreate($order->customer_name, $order->customer_phone);

            if ($customer) {
                $order->customer_id = $customer->id;
                $order->customer_name = $order->customer_name ?: $customer->name;
                $order->save();
            }
        }

        ActivityLogger::log(
            'order.create',
            'Tạo đơn mang về '.$order->code.' – kênh: '.$order->channel_label,
            [
                'order' => $order,
                'meta' => [
                    'channel' => $order->channel,
                    'channel_type' => $order->channel_type,
                    'customer' => $order->customer_name,
                    'phone' => $order->customer_phone,
                ],
            ],
        );

        BoardBroadcaster::push('takeaway.created');

        return redirect()->route('order.edit', $order);
    }

    public function edit(Order $order): View|RedirectResponse
    {
        if (! $order->isOpen()) {
            return redirect()
                ->route('order.pos')
                ->withErrors(['order' => "Đơn {$order->code} đã kết thúc, không thể chỉnh sửa."]);
        }

        // Đồng bộ tổng tiền (VAT, giảm giá) theo cấu hình hiện tại khi mở đơn;
        // chỉ tính lại trong bộ nhớ, dữ liệu được lưu ở lần thao tác kế tiếp.
        $order->recalculate();

        $categories = ProductCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->with([
                'products' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('sort_order'),
                'products.variants' => fn ($query) => $query->where('is_active', true),
                'products.modifierGroups' => fn ($query) => $query->where('is_active', true),
                'products.modifierGroups.modifiers' => fn ($query) => $query->where('is_active', true),
            ])
            ->get();

        $categories = $categories->filter(fn (ProductCategory $category) => $category->products->isNotEmpty())->values();

        $catalog = $categories->map(fn (ProductCategory $category) => [
            'id' => $category->id,
            'name' => $category->name,
            'products' => $category->products->map(fn ($product) => [
                'id' => $product->id,
                'name' => $product->name,
                'image' => $product->image_url,
                'variants' => $product->variants->map(fn ($variant) => [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'price' => (float) $variant->price,
                    'price_text' => vnd($variant->price),
                ])->values(),
                'modifier_groups' => $product->modifierGroups->map(fn ($group) => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'selection_type' => $group->selection_type,
                    'min_select' => (int) $group->min_select,
                    'max_select' => (int) $group->max_select,
                    'modifiers' => $group->modifiers->map(fn ($modifier) => [
                        'id' => $modifier->id,
                        'name' => $modifier->name,
                        'price' => (float) $modifier->price,
                        'price_text' => vnd($modifier->price),
                        'is_default' => (bool) $modifier->is_default,
                    ])->values(),
                ])->values(),
            ])->values(),
        ])->values();

        $transferTables = DiningTable::query()
            ->with(['area:id,name', 'openOrder:id,dining_table_id,code'])
            ->where('is_active', true)
            ->orderBy('area_id')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (DiningTable $table) => [
                'id' => $table->id,
                'code' => $table->table_code,
                'name' => $table->name,
                'capacity' => (int) $table->capacity,
                'area_id' => $table->area_id,
                'area' => $table->area?->name,
                'status' => $table->openOrder ? 'occupied' : $table->status,
                'order_code' => $table->openOrder?->code,
                'is_current' => (int) $order->dining_table_id === (int) $table->id,
            ])
            ->values();

        $transferAreas = DiningArea::query()
            ->active()
            ->orderBy('sort_order')
            ->get(['id', 'name', 'code']);

        // Đơn đang mở khác — nguồn để gộp vào đơn hiện tại. Chỉ lấy đơn có món,
        // kèm bàn/kênh để thu ngân nhận diện nhanh. Mỗi dòng mang thêm cờ
        // "hôm nay" / "quá 24h" để giao diện mặc định ẩn đơn cũ và cảnh báo.
        $now = now();
        $startOfToday = $now->copy()->startOfDay();
        $staleBefore = $now->copy()->subHours(24);
        $activeShiftId = Shift::activeFor(auth()->id())?->id;

        $mergeCandidates = Order::query()
            ->with(['items:id,order_id,quantity', 'table:id,name,area_id', 'table.area:id,name'])
            ->whereKeyNot($order->id)
            ->open()
            ->latest('id')
            ->get()
            ->filter(fn (Order $candidate) => $candidate->items->isNotEmpty())
            ->map(function (Order $candidate) use ($startOfToday, $staleBefore, $activeShiftId) {
                $createdAt = $candidate->created_at;

                return [
                    'id' => $candidate->id,
                    'code' => $candidate->code,
                    'type' => $candidate->type,
                    'type_label' => $candidate->isTakeaway() ? 'Mang về' : 'Tại bàn',
                    'table' => $candidate->table?->name,
                    'table_area' => $candidate->table?->area?->name,
                    'channel_label' => $candidate->channel_label,
                    'is_online' => $candidate->isOnlineOrder(),
                    'total' => (float) $candidate->total,
                    'total_text' => vnd($candidate->total),
                    'item_count' => $candidate->items->count(),
                    'quantity_total' => (float) $candidate->items->sum('quantity'),
                    'opened_for' => $createdAt?->diffForHumans(short: true),
                    'created_at' => $createdAt?->toIso8601String(),
                    'created_ts' => $createdAt?->getTimestampMs(),
                    // Mặc định chỉ hiện đơn của hôm nay hoặc thuộc ca đang mở.
                    'is_today' => $createdAt !== null && $createdAt->greaterThanOrEqualTo($startOfToday),
                    'in_shift' => $activeShiftId !== null
                        && (int) $candidate->shift_id === (int) $activeShiftId,
                    // Đơn mở quá 24h: gần như chắc chắn là đơn bỏ quên.
                    'is_stale' => $createdAt !== null && $createdAt->lessThan($staleBefore),
                ];
            })
            ->values();

        $mergeStaleCount = $mergeCandidates->where('is_stale', true)->count();

        // Ca để thu tiền: ca đang mở của đơn, nếu không có thì ca đang mở của người dùng.
        $orderShift = $order->shift_id ? Shift::query()->find($order->shift_id) : null;
        $checkoutShift = ($orderShift && $orderShift->isOpen())
            ? $orderShift
            : Shift::activeFor(auth()->id());

        return view('order::pos.order', [
            'order' => $order->load(['items', 'table.area']),
            'orderPayload' => OrderPayload::make($order),
            'catalog' => $catalog,
            'categories' => $categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'transferTables' => $transferTables,
            'transferAreas' => $transferAreas,
            'mergeCandidates' => $mergeCandidates,
            'mergeStaleCount' => $mergeStaleCount,
            'takeawayChannels' => Order::channels(Order::TAKEAWAY_CHANNELS),
            'checkoutShift' => $checkoutShift,
            'catalogHealth' => CatalogHealth::check(),
            // Thông tin ngân hàng thụ hưởng để hộp thoại Thanh toán → Chuyển khoản vẽ
            // mã VietQR động đúng số tiền của đơn (null khi tắt / chưa cấu hình).
            'vietQr' => setting_bool('vietqr_enabled', true) ? VietQr::config() : null,
        ]);
    }

    /**
     * Đóng các đơn mở đã quá 24h (đơn bỏ quên).
     *
     * Chỉ đóng đơn KHÔNG có món đã gửi bếp và đang ở trạng thái nháp/đang phục
     * vụ. Đơn có món đã gửi bếp phải xử lý thủ công để tránh mất doanh thu.
     * Đơn được chuyển sang "Đã hủy" kèm ghi chú hệ thống, không xóa dữ liệu.
     */
    public function closeStaleOrders(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'order_ids' => ['nullable', 'array'],
            'order_ids.*' => ['integer', 'exists:orders,id'],
        ]);

        $cutoff = now()->subHours(24);

        $query = Order::query()
            ->open()
            ->where('created_at', '<', $cutoff);

        if (! empty($data['order_ids'])) {
            $query->whereIn('id', $data['order_ids']);
        }

        $orders = $query->with('items:id,order_id,sent_to_kitchen_at')->get();

        $closed = [];
        $skipped = [];

        foreach ($orders as $stale) {
            $hasSent = $stale->items->contains(fn ($item) => $item->sent_to_kitchen_at !== null);

            if ($hasSent) {
                $skipped[] = $stale->code;

                continue;
            }

            $stale->status = Order::STATUS_CANCELLED;
            $stale->note = trim(($stale->note ? $stale->note.' ' : '').'[Hệ thống] Tự đóng đơn mở quá 24h.');
            $stale->save();

            $this->releaseTable($stale);

            $closed[] = $stale->code;
        }

        if ($closed) {
            ActivityLogger::log(
                'order.stale_close',
                'Tự đóng '.count($closed).' đơn mở quá 24h: '.implode(', ', $closed),
                ['meta' => ['closed' => $closed, 'skipped' => $skipped]],
            );

            BoardBroadcaster::push('order.stale_closed');
        }

        return response()->json([
            'closed' => $closed,
            'skipped' => $skipped,
            'message' => $closed
                ? 'Đã đóng '.count($closed).' đơn mở quá 24h.'.(count($skipped) ? ' Bỏ qua '.count($skipped).' đơn đã gửi bếp.' : '')
                : ($skipped ? 'Không đóng đơn nào: '.count($skipped).' đơn đã gửi bếp cần xử lý tay.' : 'Không có đơn nào quá 24h.'),
        ]);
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
