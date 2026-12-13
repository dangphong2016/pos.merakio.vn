<?php

namespace App\Modules\Audit\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Models\ActivityLog;
use App\Modules\Order\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $base = ActivityLog::query()->filter($filters);

        $logs = (clone $base)
            ->with('user:id,name,role')
            ->orderByDesc('id')
            ->paginate(60)
            ->withQueryString();

        $stats = [
            'total' => (clone $base)->count(),
            'staff' => (clone $base)->whereNotNull('user_id')->distinct()->count('user_id'),
            'orders' => (clone $base)->where('action', 'order.create')->count(),
            'revenue' => (float) (clone $base)->where('action', 'order.checkout')->sum('amount'),
            'cancels' => (clone $base)->where('action', 'order.cancel')->count(),
            'discounts' => (float) (clone $base)->where('action', 'order.discount')->sum('amount'),
            'prints' => (clone $base)->where('category', ActivityLog::CATEGORY_PRINT)->count(),
        ];

        $staff = (clone $base)
            ->whereNotNull('user_id')
            ->selectRaw(
                'user_id, MAX(user_name) as user_name, MAX(user_role) as user_role, COUNT(*) as total, '
                .'SUM(action = ?) as created, SUM(action = ?) as checkouts, SUM(action = ?) as cancels, '
                .'SUM(action = ?) as discounts, COALESCE(SUM(CASE WHEN action = ? THEN amount ELSE 0 END), 0) as revenue',
                ['order.create', 'order.checkout', 'order.cancel', 'order.discount', 'order.checkout'],
            )
            ->groupBy('user_id')
            ->orderByDesc('total')
            ->get();

        return view('audit::index', [
            'logs' => $logs,
            'stats' => $stats,
            'staff' => $staff,
            'filters' => $filters,
            'presets' => $this->presets(),
            'users' => $this->staffOptions(),
            'categories' => ActivityLog::CATEGORIES,
            'actions' => collect(ActivityLog::ACTIONS)
                ->map(fn (array $meta, string $action) => ['action' => $action, 'label' => $meta[0], 'category' => $meta[1]])
                ->values(),
        ]);
    }

    /**
     * Options for the "Nhân viên" filter: every live account, plus archived
     * (soft-deleted) ones that still have journal entries so their history
     * stays reachable.
     */
    private function staffOptions()
    {
        $archivedWithLogs = ActivityLog::query()->whereNotNull('user_id')->distinct()->pluck('user_id');

        return User::withTrashed()
            ->where(function ($query) use ($archivedWithLogs) {
                $query->whereNull('deleted_at')->orWhereIn('id', $archivedWithLogs);
            })
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'deleted_at']);
    }

    /** Timeline for a single order (drill-down from the journal or the order screen). */
    public function order(Order $order): View
    {
        $logs = ActivityLog::query()
            ->with('user:id,name,role')
            ->where('order_id', $order->id)
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        return view('audit::order', [
            'order' => $order->load(['items', 'table.area', 'creator']),
            'logs' => $logs,
        ]);
    }

    /** CSV export of the current filter (UTF-8 BOM + ";" for Vietnamese Excel). */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);

        $query = ActivityLog::query()
            ->filter($filters)
            ->orderByDesc('id')
            ->limit(20000);

        $filename = 'nhat-ky-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Thời gian', 'Nhân viên', 'Vai trò', 'Nhóm', 'Hành động',
                'Nội dung', 'Mã đơn', 'Bàn', 'Số tiền', 'IP', 'Thành phố', 'Quốc gia', 'Trình duyệt', 'User-Agent',
            ], ';');

            foreach ($query->cursor() as $log) {
                fputcsv($out, [
                    $log->created_at?->format('d/m/Y H:i:s'),
                    csv_cell($log->user_name),
                    csv_cell($log->user_role),
                    csv_cell($log->category_label),
                    csv_cell($log->action_label),
                    csv_cell($log->description),
                    csv_cell($log->order_code),
                    csv_cell($log->table_name),
                    $log->amount !== null ? (float) $log->amount : '',
                    csv_cell($log->ip_address),
                    csv_cell($log->geo_label),
                    csv_cell($log->geo_country_code),
                    csv_cell($log->browser_label),
                    csv_cell($log->user_agent),
                ], ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Resolve filters from the query string.
     *
     * @return array{from: Carbon|null, to: Carbon|null, user_id: int|null, category: string|null, action: string|null, q: string|null, preset: string}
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
        } else {
            $preset = in_array($preset, ['today', 'yesterday', '7d', '30d'], true) ? $preset : 'today';
            [$from, $to] = $this->presetRange($preset);
        }

        return [
            'from' => $from,
            'to' => $to,
            'user_id' => $request->integer('user_id') ?: null,
            'category' => $request->filled('category') ? (string) $request->query('category') : null,
            'action' => $request->filled('action') ? (string) $request->query('action') : null,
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
     * Preset chips with their query string.
     *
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
