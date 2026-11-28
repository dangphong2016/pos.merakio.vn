<?php

namespace App\Modules\Order\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Order\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Danh sách đơn đã/đang bán trong ngày.
 *
 * Sau khi thu tiền, đơn rời sơ đồ bàn và danh sách mang về. Màn này là nơi
 * tra cứu lại: lọc theo thời gian/trạng thái/hình thức, in lại bill và gửi
 * lại bill cho khách (link có chữ ký + nội dung copy sẵn cho Zalo/SMS).
 */
class OrderHistoryController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $manager = $user->canManageStore();
        $filters = $this->filters($request);

        $base = $this->query($filters);

        $orders = (clone $base)
            ->with(['table:id,name,area_id', 'table.area:id,name', 'creator:id,name,username,role', 'splitParent:id,code', 'mergedInto:id,code'])
            ->withSum('items as item_qty', 'quantity')
            ->orderByDesc('checked_out_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $stats = [
            'orders' => (clone $base)->count(),
            'revenue' => (float) (clone $base)
                ->whereIn('status', [Order::STATUS_COMPLETED, Order::STATUS_REFUNDED])
                ->sum('total'),
            'cash' => (float) (clone $base)
                ->whereIn('status', [Order::STATUS_COMPLETED, Order::STATUS_REFUNDED])
                ->where('payment_method', 'cash')
                ->sum('total'),
            'transfer' => (float) (clone $base)
                ->whereIn('status', [Order::STATUS_COMPLETED, Order::STATUS_REFUNDED])
                ->where('payment_method', 'transfer')
                ->sum('total'),
            'cancelled' => (clone $base)->where('status', Order::STATUS_CANCELLED)->count(),
            'refunded' => (float) (clone $base)->sum('refunded_amount'),
        ];

        return view('order::history', [
            'orders' => $orders,
            'stats' => $stats,
            'filters' => $filters,
            'presets' => $this->presets(),
            'staff' => $manager
                ? User::query()->orderBy('name')->get(['id', 'name', 'role'])
                : collect(),
            'manager' => $manager,
        ]);
    }

    /**
     * Chuẩn bị dữ liệu gửi lại bill: link công khai có chữ ký (7 ngày) và
     * nội dung tin nhắn copy sẵn cho Zalo/SMS. Không tự gửi thay nhân viên.
     */
    public function share(Request $request, Order $order): JsonResponse
    {
        if (! in_array($order->status, [Order::STATUS_COMPLETED, Order::STATUS_REFUNDED], true)) {
            throw ValidationException::withMessages([
                'order' => 'Chỉ gửi lại bill được cho đơn đã thanh toán. Đơn '.$order->code
                    .' đang ở trạng thái "'.$order->status_label.'".',
            ]);
        }

        $channel = (string) $request->query('channel', 'view');
        $channel = in_array($channel, ['view', 'zalo', 'sms', 'copy'], true) ? $channel : 'view';

        $order->loadMissing(['items.modifiers', 'table.area', 'creator']);

        $link = URL::temporarySignedRoute(
            'order.receipt.public',
            now()->addDays(7),
            ['order' => $order->id],
        );

        $text = $this->messageText($order, $link);

        ActivityLogger::log(
            'print.receipt_share',
            'Gửi lại bill đơn '.$order->code.' ('.vnd($order->total).') – '.match ($channel) {
                'zalo' => 'qua Zalo',
                'sms' => 'qua SMS',
                'copy' => 'sao chép nội dung/link',
                default => 'mở hộp thoại gửi bill',
            },
            [
                'order' => $order,
                'amount' => (float) $order->total,
                'meta' => [
                    'channel' => $channel,
                    'phone' => $order->customer_phone,
                ],
            ],
        );

        return response()->json([
            'link' => $link,
            'text' => $text,
            'phone' => $order->customer_phone,
            'phone_digits' => $this->phoneDigits($order->customer_phone),
            'expires_at' => now()->addDays(7)->format('d/m/Y'),
        ]);
    }

    private function messageText(Order $order, string $link): string
    {
        $store = config('pos.store_name', 'Siêu Thị Trà Sữa');
        $lines = [];
        $lines[] = $store.' - Hóa đơn '.$order->code;
        $lines[] = 'Thời gian: '.($order->checked_out_at ?? $order->created_at ?? now())->format('H:i d/m/Y');
        $lines[] = 'Hình thức: '.($order->table?->name ?? 'Mang về')
            .($order->table?->area ? ' · '.$order->table->area->name : '');

        $lines[] = '';
        foreach ($order->items as $item) {
            $qty = rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',');
            $lines[] = $qty.' x '.$item->name.' = '.vnd($item->line_total);
        }
        $lines[] = '';

        if ((float) $order->discount_total > 0) {
            $lines[] = 'Giảm giá: -'.vnd($order->discount_total);
        }
        $lines[] = 'TỔNG CỘNG: '.vnd($order->total);
        if ((float) $order->refunded_amount > 0) {
            $lines[] = 'Đã hoàn tiền: '.vnd($order->refunded_amount);
        }
        $lines[] = '';
        $lines[] = 'Xem hóa đơn: '.$link;

        return implode("\n", $lines);
    }

    private function phoneDigits(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '84') && strlen($digits) > 9) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }

    private function query(array $filters)
    {
        return Order::query()
            ->when($filters['from'], fn ($q, $from) => $q->whereRaw(
                'COALESCE(checked_out_at, created_at) >= ?',
                [$from->copy()->startOfDay()->toDateTimeString()],
            ))
            ->when($filters['to'], fn ($q, $to) => $q->whereRaw(
                'COALESCE(checked_out_at, created_at) <= ?',
                [$to->copy()->endOfDay()->toDateTimeString()],
            ))
            ->when($filters['status'], function ($q, $status) {
                $status === 'paid'
                    ? $q->whereIn('status', [Order::STATUS_COMPLETED, Order::STATUS_REFUNDED])
                    : ($status === 'open'
                        ? $q->whereIn('status', Order::OPEN_STATUSES)
                        : $q->where('status', $status));
            })
            ->when($filters['type'], fn ($q, $type) => $q->where('type', $type))
            ->when($filters['channel_type'], fn ($q, $group) => $q->where('channel_type', $group))
            ->when($filters['payment'], fn ($q, $method) => $q->where('payment_method', $method))
            ->when($filters['user_id'], fn ($q, $id) => $q->where('created_by', (int) $id))
            ->when($filters['q'], function ($q, $keyword) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($keyword)).'%';
                $q->where(fn ($inner) => $inner
                    ->where('code', 'like', $like)
                    ->orWhere('customer_name', 'like', $like)
                    ->orWhere('customer_phone', 'like', $like));
            });
    }

    /**
     * @return array{from: Carbon|null, to: Carbon|null, status: string|null, type: string|null, channel_type: string|null, payment: string|null, user_id: int|null, q: string|null, preset: string}
     */
    private function filters(Request $request): array
    {
        $preset = (string) $request->query('preset', '');
        $from = $this->parseDate($request->query('from'));
        $to = $this->parseDate($request->query('to'));

        if ($preset === 'all') {
            $from = $to = null;
        } elseif ($from || $to) {
            $preset = 'custom';
            if (! $from) {
                $from = $to?->copy();
            }
            if (! $to) {
                $to = $from?->copy();
            }
        } else {
            $preset = in_array($preset, ['today', 'yesterday', '7d', '30d'], true) ? $preset : 'today';
            [$from, $to] = $this->presetRange($preset);
        }

        return [
            'from' => $from,
            'to' => $to,
            'status' => $request->filled('status') ? (string) $request->query('status') : null,
            'type' => in_array($request->query('type'), [Order::TYPE_DINE_IN, Order::TYPE_TAKEAWAY], true)
                ? (string) $request->query('type')
                : null,
            'channel_type' => in_array($request->query('channel_type'), [Order::CHANNEL_TYPE_ONLINE, Order::CHANNEL_TYPE_OFFLINE], true)
                ? (string) $request->query('channel_type')
                : null,
            'payment' => in_array($request->query('payment'), ['cash', 'transfer'], true)
                ? (string) $request->query('payment')
                : null,
            'user_id' => $request->integer('user_id') ?: null,
            'q' => $request->filled('q') ? trim((string) $request->query('q')) : null,
            'preset' => $preset,
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function presetRange(string $preset): array
    {
        $today = Carbon::today();

        return match ($preset) {
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            '7d' => [$today->copy()->subDays(6), $today->copy()],
            '30d' => [$today->copy()->subDays(29), $today->copy()],
            default => [$today->copy(), $today->copy()],
        };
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
     * @return array<string, array{label: string, query: array<string, string>}>
     */
    private function presets(): array
    {
        return [
            'today' => ['label' => 'Hôm nay', 'query' => ['preset' => 'today']],
            'yesterday' => ['label' => 'Hôm qua', 'query' => ['preset' => 'yesterday']],
            '7d' => ['label' => '7 ngày', 'query' => ['preset' => '7d']],
            '30d' => ['label' => '30 ngày', 'query' => ['preset' => '30d']],
            'all' => ['label' => 'Tất cả', 'query' => ['preset' => 'all']],
        ];
    }
}
