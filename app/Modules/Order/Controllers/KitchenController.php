<?php

namespace App\Modules\Order\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Order\Models\OrderItemModifier;
use App\Modules\Order\Support\BoardBroadcaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class KitchenController extends Controller
{
    /** Kitchen display board (KDS). */
    public function index(): View
    {
        return view('order::kitchen.index', [
            'board' => $this->board(),
        ]);
    }

    /** JSON board for polling. */
    public function data(): JsonResponse
    {
        return response()->json($this->board());
    }

    /** Move an item through queued → making → ready → served. */
    public function updateStatus(Request $request, OrderItem $item): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:queued,making,ready,served'],
        ]);

        $item->loadMissing('order');
        abort_unless($item->order && $item->order->isOpen(), 423, 'Đơn đã kết thúc.');

        $status = $data['status'];
        $now = now();

        $item->status = $status;

        match ($status) {
            OrderItem::STATUS_MAKING => $item->started_at ??= $now,
            OrderItem::STATUS_READY => $item->ready_at ??= $now,
            OrderItem::STATUS_SERVED => $item->served_at ??= $now,
            default => null,
        };

        $item->save();

        BoardBroadcaster::push('kitchen.item');

        ActivityLogger::log(
            'kitchen.item',
            'Bếp: '.$item->name.' → '.$item->status_label.' (đơn '.$item->order->code.')',
            [
                'order' => $item->order,
                'subject' => $item,
                'meta' => ['status' => $item->status_label],
            ],
        );

        return response()->json([
            'item' => [
                'id' => $item->id,
                'status' => $item->status,
                'status_label' => $item->status_label,
            ],
            'board' => $this->board(),
        ]);
    }

    /** Print ticket for the bar/kitchen: no prices, big text. */
    public function ticket(Request $request, Order $order): View
    {
        $order->loadMissing(['items.modifiers', 'table.area', 'creator']);

        $sent = $order->items->filter(fn (OrderItem $item) => $item->isSentToKitchen())->values();
        $items = $sent->isNotEmpty() ? $sent : $order->items;

        ActivityLogger::log(
            'print.kitchen_ticket',
            'In phiếu bếp đơn '.$order->code.' ('.$items->count().' món)',
            [
                'order' => $order,
                'meta' => ['items' => $items->count()],
                'dedupe' => 2,
            ],
        );

        return view('order::kitchen.ticket', [
            'order' => $order,
            'items' => $items,
            'autoPrint' => $request->boolean('auto'),
            'printedAt' => now(),
        ]);
    }

    /** Cup labels, one per drink (quantity aware). */
    public function labels(Request $request, Order $order): View
    {
        $order->loadMissing(['items.modifiers', 'table.area']);

        $sent = $order->items->filter(fn (OrderItem $item) => $item->isSentToKitchen())->values();
        $items = $sent->isNotEmpty() ? $sent : $order->items;

        $labels = collect();

        foreach ($items as $item) {
            $copies = max(1, (int) ceil((float) $item->quantity));

            for ($copy = 1; $copy <= $copies; $copy++) {
                $labels->push(['item' => $item, 'copy' => $copy, 'copies' => $copies]);
            }

            if ($labels->count() >= 60) {
                break;
            }
        }

        ActivityLogger::log(
            'print.labels',
            'In '.$labels->count().' tem ly của đơn '.$order->code,
            [
                'order' => $order,
                'meta' => ['items' => $labels->count()],
                'dedupe' => 2,
            ],
        );

        return view('order::kitchen.labels', [
            'order' => $order,
            'labels' => $labels,
            'autoPrint' => $request->boolean('auto'),
            'printedAt' => now(),
        ]);
    }

    /**
     * @return array{stats: array<string, int>, orders: array<int, array<string, mixed>>}
     */
    private function board(): array
    {
        $orders = Order::query()
            ->open()
            ->with(['items.modifiers', 'table.area'])
            ->whereHas('items', fn ($query) => $query
                ->whereNotNull('sent_to_kitchen_at')
                ->whereIn('status', OrderItem::KITCHEN_STATUSES))
            ->orderBy('created_at')
            ->get();

        $stats = [
            'queued' => 0,
            'making' => 0,
            'ready' => 0,
        ];

        $payload = $orders->map(function (Order $order) use (&$stats) {
            $items = $order->items
                ->filter(fn (OrderItem $item) => $item->isSentToKitchen()
                    && in_array($item->status, OrderItem::KITCHEN_STATUSES, true))
                ->sortBy(fn (OrderItem $item) => $item->sent_to_kitchen_at?->timestamp ?? 0)
                ->values();

            foreach ($items as $item) {
                $key = $item->status;
                if (isset($stats[$key])) {
                    $stats[$key]++;
                }
            }

            return [
                'id' => $order->id,
                'code' => $order->code,
                'short_code' => substr($order->code, -4),
                'type' => $order->type,
                'type_label' => $order->isTakeaway() ? 'Mang về' : 'Tại bàn',
                'source' => $order->source ?? Order::SOURCE_POS,
                'is_qr' => $order->isQrOrder(),
                'table' => $order->table?->name,
                'area' => $order->table?->area?->name,
                'note' => $order->note,
                'opened_for' => $order->created_at?->diffForHumans(short: true),
                'items' => $items->map(fn (OrderItem $item) => [
                    'id' => $item->id,
                    'name' => $item->name,
                    'quantity' => (float) $item->quantity,
                    'note' => $item->note,
                    'modifiers_text' => $this->modifiersText($item),
                    'status' => $item->status,
                    'status_label' => $item->status_label,
                    'sent_at' => $item->sent_to_kitchen_at?->toIso8601String(),
                    'wait_minutes' => (int) ($item->sent_to_kitchen_at?->diffInMinutes(now()) ?? 0),
                ])->all(),
            ];
        })->filter(fn (array $order) => count($order['items']) > 0)->values();

        return [
            'stats' => $stats,
            'orders' => $payload->all(),
            'server_time' => now()->toIso8601String(),
        ];
    }

    private function modifiersText(OrderItem $item): string
    {
        /** @var Collection<int, OrderItemModifier> $modifiers */
        $modifiers = $item->modifiers;

        return $modifiers
            ->map(fn ($modifier) => $modifier->name)
            ->implode(' · ');
    }
}
