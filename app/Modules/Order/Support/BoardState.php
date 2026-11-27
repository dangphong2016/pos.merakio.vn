<?php

namespace App\Modules\Order\Support;

use App\Modules\Order\Models\DiningArea;
use App\Modules\Order\Models\DiningTable;
use App\Modules\Order\Models\Order;

/**
 * Single source of truth for the POS board payload (tables + open takeaway
 * orders + counters). Used both for the first page render and for the
 * realtime broadcast so both views always look identical.
 */
class BoardState
{
    /**
     * @return array{tables: \Illuminate\Support\Collection, takeaways: \Illuminate\Support\Collection, stats: array<string, mixed>}
     */
    public static function make(): array
    {
        $tables = DiningTable::query()
            ->with(['area:id,name', 'openOrder.items'])
            ->visible()
            ->orderBy('area_id')
            ->orderBy('sort_order')
            ->get();

        $tablesPayload = $tables->map(function (DiningTable $table) {
            $order = $table->openOrder;

            return [
                'id' => $table->id,
                'code' => $table->table_code,
                'name' => $table->name,
                'capacity' => (int) $table->capacity,
                'area_id' => $table->area_id,
                'area' => $table->area?->name,
                'status' => $order ? 'occupied' : $table->status,
                'order' => $order ? self::orderSummary($order) : null,
            ];
        })->values();

        $takeaways = Order::query()
            ->with('items')
            ->where('type', Order::TYPE_TAKEAWAY)
            ->open()
            ->latest('id')
            ->get()
            ->map(fn (Order $order) => self::orderSummary($order))
            ->values();

        $revenueToday = (float) Order::query()
            ->where('status', Order::STATUS_COMPLETED)
            ->whereDate('checked_out_at', now()->toDateString())
            ->sum('total');

        $stats = [
            'total' => $tables->count(),
            // Tinh tu payload da tinh status theo don mo: neu cot dining_tables.status
            // bi lech thi so lieu van dung voi nhung gi the ban dang hien thi.
            'available' => $tablesPayload->where('status', 'available')->count(),
            'occupied' => $tablesPayload->where('status', 'occupied')->count(),
            'reserved' => $tablesPayload->where('status', 'reserved')->count(),
            'takeaway_open' => $takeaways->count(),
            'revenue_today' => $revenueToday,
            'revenue_today_text' => vnd_short($revenueToday),
        ];

        return [
            'tables' => $tablesPayload,
            'takeaways' => $takeaways,
            'stats' => $stats,
        ];
    }

    /**
     * Compact order projection: everything the board cards render and nothing
     * else, so realtime payloads stay small even with many open orders.
     *
     * @return array<string, mixed>
     */
    private static function orderSummary(Order $order): array
    {
        return [
            'id' => $order->id,
            'code' => $order->code,
            'type' => $order->type,
            'source' => $order->source ?? Order::SOURCE_POS,
            'channel' => $order->channel,
            'channel_label' => $order->channel_label,
            'channel_type' => $order->channel_type,
            'is_online' => $order->isOnlineOrder(),
            'is_qr' => $order->isQrOrder(),
            'status' => $order->status,
            'customer_name' => $order->customer_name,
            'total' => (float) $order->total,
            'total_text' => vnd($order->total),
            'item_count' => $order->items->count(),
            'quantity_total' => (float) $order->items->sum('quantity'),
            'created_at' => $order->created_at?->toIso8601String(),
            'opened_for' => $order->created_at?->diffForHumans(short: true),
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public static function areas()
    {
        return DiningArea::query()
            ->active()
            ->orderBy('sort_order')
            ->get(['id', 'name', 'code']);
    }
}
