<?php

namespace App\Modules\Shift\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Order\Models\Order;
use App\Modules\Shift\Models\Shift;
use App\Modules\Shift\Models\ShiftCashCount;
use App\Modules\Shift\Models\ShiftHandover;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ShiftController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $shift = Shift::activeFor($user->id);

        if ($shift) {
            return $this->dashboard($shift);
        }

        return view('shift::index', [
            'shift' => null,
            'recent' => Shift::query()
                ->where('user_id', $user->id)
                ->latest('id')
                ->limit(6)
                ->get(),
            'openShifts' => $user->canManageStore() ? Shift::activeShifts() : collect(),
            'today' => Shift::query()
                ->whereDate('opened_at', today())
                ->when(! $user->canManageStore(), fn ($q) => $q->where('user_id', $user->id))
                ->latest('id')
                ->get(),
        ]);
    }

    public function open(Request $request): View|RedirectResponse
    {
        if ($existing = Shift::activeFor($request->user()->id)) {
            return redirect()
                ->route('shift.show', $existing)
                ->with('info', "Bạn đang có ca {$existing->code} chưa đóng.");
        }

        return view('shift::open', [
            'denominations' => Shift::DENOMINATIONS,
            'suggested' => 500000,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($existing = Shift::activeFor($user->id)) {
            return redirect()->route('shift.show', $existing);
        }

        $data = $request->validate([
            'opening_cash' => ['nullable', 'numeric', 'min:0'],
            'opening_note' => ['nullable', 'string', 'max:500'],
            'denominations' => ['nullable', 'array'],
            'denominations.*' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $counted = $this->cashFromDenominations($data['denominations'] ?? []);
        $openingCash = $counted > 0 ? $counted : (float) ($data['opening_cash'] ?? 0);

        $shift = DB::transaction(function () use ($user, $openingCash, $data, $counted) {
            $shift = Shift::createWithCode([
                'user_id' => $user->id,
                'opened_by' => $user->id,
                'status' => Shift::STATUS_OPEN,
                'opened_at' => now(),
                'opening_cash' => $openingCash,
                'opening_note' => $data['opening_note'] ?? null,
            ]);

            if ($counted > 0) {
                $this->saveCashCounts($shift, Shift::PHASE_OPENING, $data['denominations'] ?? [], $user->id);
            }

            $shift->addEvent('open', 'Mở ca với tiền đầu ca '.vnd($openingCash), [
                'opening_cash' => $openingCash,
            ], $user->id);

            return $shift;
        });

        ActivityLogger::log('shift.open', 'Mở ca '.$shift->code.' – tiền đầu ca '.vnd($openingCash), [
            'amount' => $openingCash,
            'meta' => ['shift' => $shift->code, 'opening_cash' => $openingCash],
        ]);

        return redirect()
            ->route('shift.show', $shift)
            ->with('success', "Đã mở ca {$shift->code}.");
    }

    public function show(Request $request, Shift $shift): View
    {
        $this->authorizeShift($request, $shift);

        $summary = $shift->summary();
        $orders = $shift->orders()
            ->with(['table:id,name', 'creator:id,name', 'refunds.requester:id,name', 'refunds.approver:id,name'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('shift::show', [
            'shift' => $shift->load(['user:id,name,role', 'opener:id,name', 'closer:id,name', 'reconciler:id,name']),
            'summary' => $summary,
            'orders' => $orders,
            'refunds' => $orders->pluck('refunds')->flatten(1)->sortByDesc('id')->values(),
            'events' => $shift->events()->with('user:id,name')->limit(80)->get(),
            'handovers' => $shift->handovers()->with(['fromUser:id,name', 'toUser:id,name'])->latest('id')->get(),
            'closingCounts' => $shift->cashCounts()->where('phase', Shift::PHASE_CLOSING)->orderByDesc('denomination')->get(),
            'staff' => $this->staffOptions($shift),
        ]);
    }

    /** Kiểm đếm nhanh giữa ca (không đóng ca). */
    public function spot(Request $request, Shift $shift): RedirectResponse
    {
        $this->authorizeShift($request, $shift);
        $this->ensureOpen($shift);

        $data = $request->validate([
            'denominations' => ['required', 'array'],
            'denominations.*' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $counted = $this->cashFromDenominations($data['denominations']);
        $expected = $shift->expectedCash();
        $difference = $counted - $expected;

        DB::transaction(function () use ($shift, $data, $counted, $expected, $difference) {
            $this->saveCashCounts($shift, Shift::PHASE_SPOT, $data['denominations'], auth()->id());

            $shift->addEvent('spot', 'Kiểm đếm giữa ca: thực tế '.vnd($counted)
                .', hệ thống '.vnd($expected)
                .', chênh lệch '.vnd($difference), [
                    'counted_cash' => $counted,
                    'expected_cash' => $expected,
                    'difference' => $difference,
                    'note' => $data['note'] ?? null,
                ]);
        });

        ActivityLogger::log('shift.spot', 'Kiểm đếm ca '.$shift->code.' – chênh lệch '.vnd($difference), [
            'amount' => $difference,
            'meta' => ['shift' => $shift->code, 'counted' => $counted, 'expected' => $expected],
        ]);

        return redirect()->route('shift.show', $shift)
            ->with('success', 'Đã ghi nhận kiểm đếm: thực tế '.vnd($counted).', chênh lệch '.vnd($difference).'.');
    }

    /** Bàn giao ca cho nhân viên khác. */
    public function handover(Request $request, Shift $shift): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->id === $shift->user_id || $user->canManageStore(), 403, 'Bạn không phụ trách ca này.');
        $this->ensureOpen($shift);

        $data = $request->validate([
            'to_user_id' => ['required', 'exists:users,id'],
            'denominations' => ['required', 'array'],
            'denominations.*' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $toUser = User::query()->whereKey($data['to_user_id'])->where('is_active', true)->first();
        abort_unless($toUser, 422, 'Nhân viên nhận ca không hợp lệ hoặc đã ngừng hoạt động.');
        abort_if($toUser->id === $shift->user_id, 422, 'Ca đang do nhân viên này phụ trách.');

        if ($toUser->id !== $user->id && Shift::activeFor($toUser->id)) {
            return back()->withErrors(['to_user_id' => 'Nhân viên này đang có ca mở, không thể nhận thêm ca.']);
        }

        $counted = $this->cashFromDenominations($data['denominations']);
        $expected = $shift->expectedCash();
        $difference = $counted - $expected;
        $fromUser = $shift->user;

        DB::transaction(function () use ($shift, $data, $counted, $toUser, $fromUser, $difference, $expected) {
            $this->saveCashCounts($shift, Shift::PHASE_HANDOVER, $data['denominations'], auth()->id());

            ShiftHandover::create([
                'shift_id' => $shift->id,
                'from_user_id' => $fromUser?->id,
                'to_user_id' => $toUser->id,
                'counted_cash' => $counted,
                'note' => $data['note'] ?? null,
                'accepted_at' => now(),
            ]);

            $shift->update(['user_id' => $toUser->id]);

            $shift->addEvent('handover', 'Bàn giao ca từ '.($fromUser->name ?? '—').' sang '.$toUser->name
                .'. Tiền mặt bàn giao '.vnd($counted)
                .' (chênh lệch '.vnd($difference).').', [
                    'from_user_id' => $fromUser?->id,
                    'from_user_name' => $fromUser?->name,
                    'to_user_id' => $toUser->id,
                    'to_user_name' => $toUser->name,
                    'counted_cash' => $counted,
                    'expected_cash' => $expected,
                    'difference' => $difference,
                    'note' => $data['note'] ?? null,
                ]);
        });

        ActivityLogger::log('shift.handover', 'Bàn giao ca '.$shift->code.' cho '.$toUser->name
            .' – tiền mặt '.vnd($counted).', chênh lệch '.vnd($difference), [
                'amount' => $counted,
                'meta' => ['shift' => $shift->code, 'to' => $toUser->name, 'difference' => $difference],
            ]);

        return redirect()->route('shift.show', $shift)
            ->with('success', 'Đã bàn giao ca cho '.$toUser->name.'.');
    }

    /** Đóng ca: chốt số liệu, lưu kiểm đếm và chênh lệch. */
    public function close(Request $request, Shift $shift): RedirectResponse
    {
        $this->authorizeShift($request, $shift);
        $this->ensureOpen($shift);

        $openOrders = $shift->orders()->open()->count();
        if ($openOrders > 0) {
            return back()->withErrors([
                'close' => "Còn {$openOrders} đơn chưa thanh toán trong ca. Hãy thanh toán hoặc hủy các đơn này trước khi đóng ca.",
            ]);
        }

        $data = $request->validate([
            'denominations' => ['required', 'array'],
            'denominations.*' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'close_note' => ['nullable', 'string', 'max:500'],
        ]);

        $counted = $this->cashFromDenominations($data['denominations']);
        $summary = $shift->liveSummary();
        $expected = (float) $summary['expected_cash'];
        $difference = $counted - $expected;

        DB::transaction(function () use ($shift, $data, $counted, $summary, $expected, $difference) {
            $this->saveCashCounts($shift, Shift::PHASE_CLOSING, $data['denominations'], auth()->id());

            $shift->update([
                'status' => Shift::STATUS_CLOSED,
                'closed_at' => now(),
                'closed_by' => auth()->id(),
                'counted_cash' => $counted,
                'expected_cash' => $expected,
                'difference' => $difference,
                'cash_revenue' => $summary['cash_revenue'],
                'transfer_revenue' => $summary['transfer_revenue'],
                'total_revenue' => $summary['total_revenue'],
                'discount_total' => $summary['discount_total'],
                'order_count' => $summary['order_count'],
                'cancelled_count' => $summary['cancelled_count'],
                'close_note' => $data['close_note'] ?? null,
            ]);

            $shift->addEvent('close', 'Đóng ca: doanh thu '.vnd($summary['total_revenue'])
                .', tiền mặt thực tế '.vnd($counted)
                .', chênh lệch '.vnd($difference), [
                    'counted_cash' => $counted,
                    'expected_cash' => $expected,
                    'difference' => $difference,
                    'cash_revenue' => $summary['cash_revenue'],
                    'transfer_revenue' => $summary['transfer_revenue'],
                    'note' => $data['close_note'] ?? null,
                ]);
        });

        ActivityLogger::log('shift.close', 'Đóng ca '.$shift->code.' – doanh thu '.vnd($summary['total_revenue'])
            .', chênh lệch tiền mặt '.vnd($difference), [
                'amount' => $summary['total_revenue'],
                'meta' => ['shift' => $shift->code, 'counted' => $counted, 'difference' => $difference],
            ]);

        $message = 'Đã đóng ca '.$shift->code.'. Chênh lệch tiền mặt: '.vnd($difference).'.';

        return redirect()->route('shift.show', $shift)
            ->with($difference == 0 ? 'success' : 'warning', $message);
    }

    /** Đối soát ca (quản lý / admin). */
    public function reconcile(Request $request, Shift $shift): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canManageStore(), 403, 'Chỉ quản lý mới được đối soát ca.');
        abort_unless($shift->isClosed(), 422, 'Chỉ đối soát ca đã đóng.');

        $data = $request->validate([
            'reconcile_status' => ['required', 'in:ok,disputed'],
            'reconcile_note' => ['nullable', 'string', 'max:500'],
        ]);

        $shift->update([
            'reconciled_at' => now(),
            'reconciled_by' => $user->id,
            'reconcile_status' => $data['reconcile_status'],
            'reconcile_note' => $data['reconcile_note'] ?? null,
        ]);

        $label = $data['reconcile_status'] === Shift::RECONCILE_OK ? 'khớp' : 'có chênh lệch';
        $shift->addEvent('reconcile', 'Đối soát ca: '.$label.($data['reconcile_note'] ? ' – '.$data['reconcile_note'] : ''), [
            'reconcile_status' => $data['reconcile_status'],
            'note' => $data['reconcile_note'] ?? null,
        ], $user->id);

        ActivityLogger::log('shift.reconcile', 'Đối soát ca '.$shift->code.': '.$label, [
            'amount' => (float) $shift->difference,
            'meta' => ['shift' => $shift->code, 'status' => $data['reconcile_status']],
        ]);

        return redirect()->route('shift.show', $shift)->with('success', 'Đã lưu đối soát ca.');
    }

    private function dashboard(Shift $shift): View
    {
        $summary = $shift->summary();

        return view('shift::dashboard', [
            'shift' => $shift->load(['user:id,name,role', 'opener:id,name']),
            'summary' => $summary,
            'orders' => $shift->orders()->with('table:id,name')->orderByDesc('id')->limit(8)->get(),
            'events' => $shift->events()->with('user:id,name')->limit(12)->get(),
            'handovers' => $shift->handovers()->with(['fromUser:id,name', 'toUser:id,name'])->latest('id')->limit(5)->get(),
            'lastSpot' => $shift->events()->where('type', 'spot')->latest('id')->first(),
            'staff' => $this->staffOptions($shift),
            'denominations' => Shift::DENOMINATIONS,
            'todayShiftCount' => Shift::query()->whereDate('opened_at', today())->count(),
        ]);
    }

    private function staffOptions(Shift $shift)
    {
        return User::query()
            ->where('is_active', true)
            ->whereIn('role', [User::ROLE_STAFF, User::ROLE_MANAGER, User::ROLE_ADMIN])
            ->whereKeyNot($shift->user_id)
            ->orderBy('name')
            ->get(['id', 'name', 'role']);
    }

    private function authorizeShift(Request $request, Shift $shift): void
    {
        $user = $request->user();
        $allowed = $user->canManageStore()
            || $user->id === $shift->user_id
            || $user->id === $shift->opened_by
            || $user->id === $shift->closed_by;

        abort_unless($allowed, 403, 'Bạn không có quyền xem ca làm việc này.');
    }

    private function ensureOpen(Shift $shift): void
    {
        abort_unless($shift->isOpen(), 422, 'Ca đã đóng, không thể thao tác.');
    }

    /** Tính tổng tiền từ số lượng theo mệnh giá. */
    private function cashFromDenominations(array $denominations): float
    {
        $total = 0;

        foreach (Shift::DENOMINATIONS as $denom) {
            $qty = (int) ($denominations[$denom] ?? 0);
            $total += $denom * max(0, $qty);
        }

        return (float) $total;
    }

    private function saveCashCounts(Shift $shift, string $phase, array $denominations, ?int $userId): void
    {
        foreach (Shift::DENOMINATIONS as $denom) {
            $qty = (int) ($denominations[$denom] ?? 0);

            if ($qty <= 0) {
                continue;
            }

            ShiftCashCount::create([
                'shift_id' => $shift->id,
                'phase' => $phase,
                'denomination' => $denom,
                'quantity' => $qty,
                'amount' => $denom * $qty,
                'counted_by' => $userId,
            ]);
        }
    }
}
