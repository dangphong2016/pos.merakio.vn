<?php

namespace App\Modules\Report\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderRefund;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Sales analytics for the store — visible to administrators only.
 */
class SalesReportController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to, $preset] = $this->range($request);

        $completed = Order::query()
            ->where('status', Order::STATUS_COMPLETED)
            ->whereBetween('checked_out_at', [$from, $to->copy()->endOfDay()])
            ->get(['id', 'code', 'type', 'source', 'channel', 'channel_type', 'total', 'discount_amount', 'promotion_discount', 'payment_method', 'created_by', 'checked_out_at']);

        // Hoàn tiền: hoàn một phần trừ vào doanh thu của đơn còn completed; hoàn toàn
        // bộ chuyển đơn sang status refunded nên đã bị loại khỏi $completed.
        $refunds = OrderRefund::query()
            ->approved()
            ->whereIn('order_id', $completed->pluck('id')->all())
            ->get(['id', 'order_id', 'amount', 'method', 'decided_at']);

        $partialRefund = (float) $refunds->sum('amount');

        $fullyRefunded = Order::query()
            ->where('status', Order::STATUS_REFUNDED)
            ->whereBetween('checked_out_at', [$from, $to->copy()->endOfDay()])
            ->get(['id', 'total']);

        $refundTotal = $partialRefund + (float) $fullyRefunded->sum('total');

        $revenue = (float) $completed->sum('total') - $partialRefund;
        $orderCount = $completed->count();
        $discount = (float) $completed->sum('discount_amount') + (float) $completed->sum('promotion_discount');

        $cancelled = Order::query()
            ->where('status', Order::STATUS_CANCELLED)
            ->whereBetween('created_at', [$from, $to->copy()->endOfDay()])
            ->get(['id', 'total']);

        $items = $this->itemsSummary($from, $to);
        $itemsSold = (float) $items->sum('qty');

        $daily = $this->dailySeries($completed, $from, $to, $refunds);
        $hourly = $this->hourlySeries($completed, $refunds);
        $channels = $this->channelBreakdown($completed, $refunds);

        $peakHour = null;
        foreach ($hourly as $row) {
            if ($row['orders'] > 0 && ($peakHour === null || $row['revenue'] > $peakHour['revenue'])) {
                $peakHour = $row;
            }
        }

        $bestDay = null;
        foreach ($daily as $row) {
            if ($row['revenue'] > 0 && ($bestDay === null || $row['revenue'] > $bestDay['revenue'])) {
                $bestDay = $row;
            }
        }

        return view('report::index', [
            'filters' => [
                'from' => $from,
                'to' => $to,
                'preset' => $preset,
            ],
            'presets' => $this->presets(),
            'stats' => [
                'revenue' => $revenue,
                'orders' => $orderCount,
                'average' => $orderCount > 0 ? $revenue / $orderCount : 0.0,
                'items' => $itemsSold,
                'discount' => $discount,
                'refunds' => $refundTotal,
                'refunded_orders' => $fullyRefunded->count(),
                'cancelled' => $cancelled->count(),
                'cancelled_value' => (float) $cancelled->sum('total'),
                'takeaway' => $completed->where('type', Order::TYPE_TAKEAWAY)->count(),
                'dine_in' => $completed->where('type', Order::TYPE_DINE_IN)->count(),
                'online_orders' => $completed->where('channel_type', Order::CHANNEL_TYPE_ONLINE)->count(),
                'offline_orders' => $completed->where('channel_type', Order::CHANNEL_TYPE_OFFLINE)->count(),
                'online_revenue' => (float) $completed->where('channel_type', Order::CHANNEL_TYPE_ONLINE)->sum('total'),
                'offline_revenue' => (float) $completed->where('channel_type', Order::CHANNEL_TYPE_OFFLINE)->sum('total'),
                'peak_hour' => $peakHour,
                'best_day' => $bestDay,
            ],
            'daily' => $daily,
            'hourly' => $hourly,
            'payments' => $this->paymentBreakdown($completed, $refunds),
            'channels' => $channels,
            'products' => $items->take(12),
            'staff' => $this->staffBreakdown($completed),
        ]);
    }

    /**
     * Resolve the date range from the query string.
     *
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function range(Request $request): array
    {
        $preset = (string) $request->query('preset', 'today');
        $from = $this->parseDate($request->query('from'));
        $to = $this->parseDate($request->query('to'));

        if ($from || $to) {
            return [
                $from ?? Carbon::today(),
                $to ?? ($from ? $from->copy() : Carbon::today()),
                'custom',
            ];
        }

        $today = Carbon::today();

        return match ($preset) {
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay(), 'yesterday'],
            '7d' => [$today->copy()->subDays(6), $today->copy(), '7d'],
            '30d' => [$today->copy()->subDays(29), $today->copy(), '30d'],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy(), 'this_month'],
            'last_month' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth(),
                $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay(),
                'last_month',
            ],
            'all' => [$this->firstOrderDate() ?? $today->copy(), $today->copy(), 'all'],
            default => [$today->copy(), $today->copy(), 'today'],
        };
    }

    private function firstOrderDate(): ?Carbon
    {
        $first = Order::query()->where('status', Order::STATUS_COMPLETED)->min('checked_out_at');

        return $first ? Carbon::parse($first)->startOfDay() : null;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Completed line items in the range, aggregated by product name.
     *
     * @return Collection<int, object{name: string, qty: float, revenue: float, orders: int}>
     */
    private function itemsSummary(Carbon $from, Carbon $to): Collection
    {
        return DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.status', Order::STATUS_COMPLETED)
            ->whereBetween('o.checked_out_at', [$from, $to->copy()->endOfDay()])
            ->selectRaw('oi.name as name, SUM(oi.quantity) as qty, SUM(oi.line_total) as revenue, COUNT(DISTINCT oi.order_id) as orders')
            ->groupBy('oi.name')
            ->orderByDesc('qty')
            ->get()
            ->map(function ($row) {
                $row->qty = (float) $row->qty;
                $row->revenue = (float) $row->revenue;
                $row->orders = (int) $row->orders;

                return $row;
            });
    }

    /**
     * Revenue per calendar day, including empty days so the chart keeps its shape.
     *
     * @param  Collection<int, Order>  $completed
     * @param  Collection<int, OrderRefund>  $refunds
     * @return array<int, array{date: string, label: string, short: string, revenue: float, orders: int, percent: float}>
     */
    private function dailySeries(Collection $completed, Carbon $from, Carbon $to, Collection $refunds = new Collection): array
    {
        $byDay = $completed->groupBy(fn (Order $order) => $order->checked_out_at?->format('Y-m-d') ?? '');
        $refundsByDay = $refunds->groupBy(fn (OrderRefund $refund) => $refund->decided_at?->format('Y-m-d') ?? '');

        $days = [];
        $cursor = $from->copy();

        while ($cursor->lessThanOrEqualTo($to)) {
            $key = $cursor->format('Y-m-d');
            $group = $byDay->get($key, collect());
            $refundForDay = (float) ($refundsByDay->get($key)?->sum('amount') ?? 0);

            $days[] = [
                'date' => $key,
                'label' => $cursor->format('d/m/Y'),
                'short' => $cursor->format('d/m'),
                'revenue' => max(0, (float) $group->sum('total') - $refundForDay),
                'refunds' => $refundForDay,
                'orders' => $group->count(),
                'percent' => 0.0,
            ];

            $cursor->addDay();
        }

        $max = max(array_map(fn (array $day) => $day['revenue'], $days) ?: [0]);

        return array_map(function (array $day) use ($max) {
            $day['percent'] = $max > 0 ? round($day['revenue'] / $max * 100, 1) : 0.0;

            return $day;
        }, $days);
    }

    /**
     * Revenue per hour of the day (0–23) across the range.
     *
     * @param  Collection<int, Order>  $completed
     * @param  Collection<int, OrderRefund>  $refunds
     * @return array<int, array{hour: int, label: string, revenue: float, orders: int, percent: float}>
     */
    private function hourlySeries(Collection $completed, Collection $refunds = new Collection): array
    {
        $rows = [];
        $max = 0.0;
        $refundsByHour = $refunds->groupBy(fn (OrderRefund $refund) => $refund->decided_at?->hour ?? 0);

        for ($hour = 0; $hour < 24; $hour++) {
            $group = $completed->filter(fn (Order $order) => $order->checked_out_at?->hour === $hour);
            $refundForHour = (float) ($refundsByHour->get($hour)?->sum('amount') ?? 0);
            $revenue = max(0, (float) $group->sum('total') - $refundForHour);
            $max = max($max, $revenue);

            $rows[] = [
                'hour' => $hour,
                'label' => str_pad((string) $hour, 2, '0', STR_PAD_LEFT).'h',
                'revenue' => $revenue,
                'orders' => $group->count(),
                'percent' => 0.0,
            ];
        }

        return array_map(function (array $row) use ($max) {
            $row['percent'] = $max > 0 ? round($row['revenue'] / $max * 100, 1) : 0.0;

            return $row;
        }, $rows);
    }

    /**
     * Doanh thu theo kênh bán (GrabFood, ShopeeFood, khách ghé mua...).
     * Doanh thu từng kênh đã trừ phần hoàn tiền của các đơn thuộc kênh đó.
     *
     * @param  Collection<int, Order>  $completed
     * @param  Collection<int, OrderRefund>  $refunds
     * @return array<int, array{key: string, label: string, group: string, icon: string, orders: int, revenue: float, percent: float}>
     */
    private function channelBreakdown(Collection $completed, Collection $refunds = new Collection): array
    {
        $refundsByOrder = $refunds->groupBy('order_id')->map(fn (Collection $group) => (float) $group->sum('amount'));

        $total = max(0, (float) $completed->sum('total') - (float) $refunds->sum('amount'));

        return $completed
            ->groupBy(fn (Order $order) => (string) ($order->channel ?: Order::CHANNEL_DINE_IN))
            ->map(function (Collection $group, string $key) use ($refundsByOrder, $total) {
                $refund = (float) $group->sum(fn (Order $order) => (float) ($refundsByOrder[$order->id] ?? 0));
                $revenue = max(0, (float) $group->sum('total') - $refund);

                return [
                    'key' => $key,
                    'label' => Order::channelLabel($key),
                    'group' => Order::channelGroup($key),
                    'icon' => Order::CHANNELS[$key]['icon'] ?? 'bi-shop',
                    'orders' => $group->count(),
                    'revenue' => $revenue,
                    'percent' => $total > 0 ? round($revenue / $total * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('revenue')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Order>  $completed
     * @param  Collection<int, OrderRefund>  $refunds
     * @return array<int, array{key: string, label: string, icon: string, revenue: float, orders: int, percent: float}>
     */
    private function paymentBreakdown(Collection $completed, Collection $refunds = new Collection): array
    {
        $labels = [
            'cash' => ['Tiền mặt', 'bi-cash-stack'],
            'transfer' => ['Chuyển khoản', 'bi-bank'],
        ];

        $total = (float) $completed->sum('total') - (float) $refunds->sum('amount');
        $refundsByMethod = $refunds->groupBy('method')->map(fn (Collection $group) => (float) $group->sum('amount'));

        return $completed
            ->groupBy(fn (Order $order) => (string) ($order->payment_method ?: 'cash'))
            ->map(function (Collection $group, string $key) use ($labels, $total, $refundsByMethod) {
                $meta = $labels[$key] ?? [ucfirst($key), 'bi-wallet2'];
                $revenue = max(0, (float) $group->sum('total') - (float) ($refundsByMethod[$key] ?? 0));

                return [
                    'key' => $key,
                    'label' => $meta[0],
                    'icon' => $meta[1],
                    'revenue' => $revenue,
                    'orders' => $group->count(),
                    'percent' => $total > 0 ? round($revenue / $total * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('revenue')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Order>  $completed
     * @return array<int, array{name: string, role: string, orders: int, revenue: float, average: float, percent: float}>
     */
    private function staffBreakdown(Collection $completed): array
    {
        $names = User::query()
            ->whereIn('id', $completed->pluck('created_by')->filter()->unique()->all())
            ->get(['id', 'name', 'role'])
            ->keyBy('id');

        $total = (float) $completed->sum('total');

        return $completed
            ->groupBy(fn (Order $order) => $order->created_by)
            ->map(function (Collection $group, $userId) use ($names, $total) {
                $user = $names->get((int) $userId);
                $revenue = (float) $group->sum('total');
                $count = $group->count();

                return [
                    'name' => $user?->name ?? 'Không rõ',
                    'role' => $user?->role_label ?? '—',
                    'orders' => $count,
                    'revenue' => $revenue,
                    'average' => $count > 0 ? $revenue / $count : 0.0,
                    'percent' => $total > 0 ? round($revenue / $total * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('revenue')
            ->values()
            ->all();
    }

    /**
     * @return array<string, array{label: string, query: array<string, string>}>
     */
    private function presets(): array
    {
        return [
            'today' => ['label' => 'Hôm nay', 'query' => ['preset' => 'today']],
            'yesterday' => ['label' => 'Hôm qua', 'query' => ['preset' => 'yesterday']],
            '7d' => ['label' => '7 ngày', 'query' => ['preset' => '7d']],
            '30d' => ['label' => '30 ngày', 'query' => ['preset' => '30d']],
            'this_month' => ['label' => 'Tháng này', 'query' => ['preset' => 'this_month']],
            'last_month' => ['label' => 'Tháng trước', 'query' => ['preset' => 'last_month']],
            'all' => ['label' => 'Tất cả', 'query' => ['preset' => 'all']],
        ];
    }
}
