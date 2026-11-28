<?php

namespace App\Modules\Customer\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerPointTransaction;
use App\Modules\Customer\Support\LoyaltyService;
use App\Modules\Order\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'tier' => (string) $request->query('tier', ''),
            'sort' => (string) $request->query('sort', 'recent'),
        ];

        $query = Customer::query();

        if ($filters['q'] !== '') {
            $term = $filters['q'];
            $digits = preg_replace('/\D+/', '', $term) ?? '';

            $query->where(function ($q) use ($term, $digits) {
                $q->where('name', 'like', '%'.$term.'%')
                    ->orWhere('code', 'like', '%'.$term.'%')
                    ->orWhere('email', 'like', '%'.$term.'%');

                if ($digits !== '') {
                    $q->orWhere('phone', 'like', '%'.$digits.'%');
                }
            });
        }

        if ($filters['tier'] !== '' && array_key_exists($filters['tier'], config('loyalty.tiers', []))) {
            $query->where('tier', $filters['tier']);
        }

        match ($filters['sort']) {
            'spent' => $query->orderByDesc('total_spent'),
            'points' => $query->orderByDesc('points_balance'),
            'name' => $query->orderBy('name'),
            default => $query->orderByDesc('last_order_at')->orderByDesc('id'),
        };

        $customers = $query->paginate(self::PER_PAGE)->withQueryString();

        $stats = [
            'total' => Customer::query()->count(),
            'with_points' => Customer::query()->where('points_balance', '>', 0)->count(),
            'points_total' => (int) Customer::query()->sum('points_balance'),
            'new_month' => Customer::query()->where('created_at', '>=', now()->startOfMonth())->count(),
        ];

        return view('customer::index', [
            'customers' => $customers,
            'filters' => $filters,
            'stats' => $stats,
            'tiers' => config('loyalty.tiers', []),
        ]);
    }

    /** Tra cứu nhanh cho POS: trả JSON, chỉ cần vài trường. */
    public function search(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        $phone = LoyaltyService::normalizePhone($term);

        if ($term === '') {
            return response()->json(['customers' => []]);
        }

        $customers = Customer::query()
            ->where(function ($q) use ($term, $phone) {
                $q->where('name', 'like', '%'.$term.'%');

                if ($phone) {
                    $q->orWhere('phone', 'like', '%'.$phone.'%');
                }
            })
            ->orderByDesc('last_order_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        return response()->json([
            'customers' => $customers->map(fn (Customer $customer) => [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'tier' => $customer->tier,
                'tier_label' => $customer->tier_label,
                'tier_icon' => $customer->tier_icon,
                'tier_color' => $customer->tier_color,
                'points_balance' => (int) $customer->points_balance,
                'points_value_text' => vnd($customer->points_value),
                'total_orders' => (int) $customer->total_orders,
                'total_spent_text' => vnd($customer->total_spent),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateCustomer($request);

        $customer = DB::transaction(function () use ($data) {
            $phone = LoyaltyService::normalizePhone($data['phone']);

            if (Customer::query()->where('phone', $phone)->exists()) {
                throw ValidationException::withMessages([
                    'phone' => 'Số điện thoại này đã có hồ sơ khách hàng.',
                ]);
            }

            $customer = Customer::query()->create([
                ...$data,
                'phone' => $phone,
                'tier' => Customer::tierForSpent(0),
            ]);

            $customer->code = 'KH'.str_pad((string) $customer->id, 5, '0', STR_PAD_LEFT);
            $customer->save();

            return $customer;
        });

        ActivityLogger::log(
            'customer.create',
            'Tạo hồ sơ khách hàng '.$customer->name,
            ['meta' => ['phone' => $customer->phone]],
        );

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', 'Đã tạo hồ sơ khách hàng '.$customer->name.'.');
    }

    public function show(Customer $customer): View
    {
        $customer->loadCount('orders');

        $orders = $customer->orders()
            ->withCount('items')
            ->orderByDesc('checked_out_at')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'orders_page');

        $transactions = $customer->pointTransactions()
            ->with(['order:id,code', 'creator:id,name'])
            ->paginate(15, ['*'], 'points_page');

        $paidOrders = $customer->orders()->where('status', Order::STATUS_COMPLETED);
        $stats = [
            'orders' => (int) $customer->total_orders,
            'spent' => (float) $customer->total_spent,
            'average' => (float) $customer->total_orders > 0
                ? (float) $customer->total_spent / (int) $customer->total_orders
                : 0,
            'last_order' => $paidOrders->max('checked_out_at'),
            'earned' => (int) $customer->pointTransactions()->where('points', '>', 0)->sum('points'),
            'redeemed' => abs((int) $customer->pointTransactions()->where('points', '<', 0)->sum('points')),
        ];

        $favorite = $customer->orders()
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.status', Order::STATUS_COMPLETED)
            ->groupBy('order_items.name')
            ->orderByRaw('SUM(order_items.quantity) DESC')
            ->limit(5)
            ->get(['order_items.name', DB::raw('SUM(order_items.quantity) as qty')]);

        return view('customer::show', [
            'customer' => $customer,
            'orders' => $orders,
            'transactions' => $transactions,
            'stats' => $stats,
            'favorites' => $favorite,
            'tiers' => config('loyalty.tiers', []),
            'redeemValue' => (float) config('loyalty.redeem.point_value', 1000),
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $data = $this->validateCustomer($request, $customer);

        $phone = LoyaltyService::normalizePhone($data['phone']);

        if (Customer::query()->where('phone', $phone)->whereKeyNot($customer->id)->exists()) {
            return back()->withErrors(['phone' => 'Số điện thoại này đã thuộc khách hàng khác.'])->withInput();
        }

        $before = $customer->only(['name', 'phone', 'email', 'birthday', 'address', 'note', 'is_active']);

        $customer->fill([...$data, 'phone' => $phone])->save();

        ActivityLogger::log(
            'customer.update',
            'Cập nhật hồ sơ khách hàng '.$customer->name,
            ['meta' => ['before' => $before, 'after' => $customer->only(array_keys($before))]],
        );

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', 'Đã cập nhật hồ sơ khách hàng.');
    }

    public function adjustPoints(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'points' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $transaction = app(LoyaltyService::class)->adjust($customer, (int) $data['points'], $data['note'] ?? null);

        ActivityLogger::log(
            'customer.points',
            (($data['points'] > 0) ? 'Cộng ' : 'Trừ ').number_format(abs((int) $data['points']), 0, ',', '.')
                .' điểm cho '.$customer->name,
            [
                'amount' => (float) $transaction->amount,
                'meta' => [
                    'points' => (int) $data['points'],
                    'balance_after' => (int) $transaction->balance_after,
                    'note' => $data['note'],
                ],
            ],
        );

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', 'Đã điều chỉnh điểm. Số dư mới: '.number_format((int) $transaction->balance_after, 0, ',', '.').' điểm.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCustomer(Request $request, ?Customer $customer = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+ .\-()]{8,}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'birthday' => ['nullable', 'date', 'before:today'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $data['is_active'] = $request->boolean('is_active', true);
        $data['birthday'] = ($data['birthday'] ?? null) ?: null;

        return $data;
    }
}
