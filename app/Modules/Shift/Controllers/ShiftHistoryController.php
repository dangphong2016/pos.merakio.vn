<?php

namespace App\Modules\Shift\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Shift\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShiftHistoryController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $manager = $user->canManageStore();
        $filters = $this->filters($request, $manager);

        $base = $this->query($filters, $user->id, $manager);

        $shifts = (clone $base)
            ->with(['user:id,name,role', 'opener:id,name', 'closer:id,name'])
            ->orderByDesc('opened_at')
            ->paginate(25)
            ->withQueryString();

        $stats = [
            'shifts' => (clone $base)->count(),
            'revenue' => (float) (clone $base)->sum('total_revenue'),
            'cash' => (float) (clone $base)->sum('counted_cash'),
            'difference' => (float) (clone $base)->sum('difference'),
            'disputed' => (clone $base)->where('reconcile_status', Shift::RECONCILE_DISPUTED)->count(),
            'open' => (clone $base)->where('status', Shift::STATUS_OPEN)->count(),
        ];

        return view('shift::history', [
            'shifts' => $shifts,
            'stats' => $stats,
            'filters' => $filters,
            'presets' => $this->presets(),
            'staff' => $manager
                ? User::query()->orderBy('name')->get(['id', 'name', 'role'])
                : collect(),
            'manager' => $manager,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        $manager = $user->canManageStore();
        $filters = $this->filters($request, $manager);

        $query = $this->query($filters, $user->id, $manager)
            ->with('user:id,name')
            ->orderByDesc('opened_at')
            ->limit(10000);

        $filename = 'lich-su-ca-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Mã ca', 'Nhân viên', 'Mở ca', 'Đóng ca', 'Thời lượng',
                'Trạng thái', 'Doanh thu', 'Tiền mặt', 'Chuyển khoản',
                'Tiền đầu ca', 'Dự kiến', 'Kiểm đếm', 'Chênh lệch',
                'Số đơn', 'Đơn hủy', 'Đối soát', 'Ghi chú đóng ca',
            ], ';');

            foreach ($query->cursor() as $shift) {
                fputcsv($out, [
                    $shift->code,
                    $shift->user?->name,
                    $shift->opened_at?->format('d/m/Y H:i'),
                    $shift->closed_at?->format('d/m/Y H:i'),
                    $shift->duration_label,
                    $shift->status_label,
                    (float) $shift->total_revenue,
                    (float) $shift->cash_revenue,
                    (float) $shift->transfer_revenue,
                    (float) $shift->opening_cash,
                    (float) $shift->expected_cash,
                    (float) $shift->counted_cash,
                    (float) $shift->difference,
                    $shift->order_count,
                    $shift->cancelled_count,
                    csv_cell($shift->reconcile_label),
                    csv_cell($shift->close_note),
                ], ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function query(array $filters, int $userId, bool $manager)
    {
        return Shift::query()
            ->when(! $manager, fn ($q) => $q->where(fn ($inner) => $inner
                ->where('user_id', $userId)
                ->orWhere('opened_by', $userId)
                ->orWhere('closed_by', $userId)))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('opened_at', '>=', $from->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('opened_at', '<=', $to->endOfDay()))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', (int) $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['reconcile'] ?? null, function ($q, $status) {
                $status === 'pending'
                    ? $q->whereNull('reconcile_status')
                    : $q->where('reconcile_status', $status);
            })
            ->when($filters['q'] ?? null, function ($q, $keyword) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($keyword)).'%';
                $q->where(fn ($inner) => $inner->where('code', 'like', $like)->orWhere('close_note', 'like', $like));
            });
    }

    /**
     * @return array{from: Carbon|null, to: Carbon|null, user_id: int|null, status: string|null, reconcile: string|null, q: string|null, preset: string}
     */
    private function filters(Request $request, bool $manager): array
    {
        $preset = (string) $request->query('preset', '');
        $from = $this->parseDate($request->query('from'));
        $to = $this->parseDate($request->query('to'));

        if ($preset === 'all') {
            $from = $to = null;
        } elseif ($from || $to) {
            $preset = 'custom';
        } else {
            $preset = in_array($preset, ['today', 'yesterday', '7d', '30d'], true) ? $preset : '30d';
            [$from, $to] = $this->presetRange($preset);
        }

        return [
            'from' => $from,
            'to' => $to,
            'user_id' => $manager && $request->integer('user_id') ? $request->integer('user_id') : null,
            'status' => $request->filled('status') ? (string) $request->query('status') : null,
            'reconcile' => $request->filled('reconcile') ? (string) $request->query('reconcile') : null,
            'q' => $request->filled('q') ? trim((string) $request->query('q')) : null,
            'preset' => $preset,
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function presetRange(string $preset): array
    {
        $today = Carbon::today();

        return match ($preset) {
            'today' => [$today->copy(), $today->copy()],
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            '7d' => [$today->copy()->subDays(6), $today->copy()],
            default => [$today->copy()->subDays(29), $today->copy()],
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
