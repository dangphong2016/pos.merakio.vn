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
use App\Modules\Order\Support\OrderPayload;
use App\Modules\Shift\Models\Shift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PosController extends Controller
{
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
        ]);
    }

    public function openTable(DiningTable $table): RedirectResponse
    {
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

            $order = Order::createWithCode([
                'type' => Order::TYPE_DINE_IN,
                'dining_table_id' => $locked->id,
                'status' => Order::STATUS_DRAFT,
                'created_by' => auth()->id(),
                'shift_id' => Shift::activeFor(auth()->id())?->id,
            ]);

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
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $order = Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'status' => Order::STATUS_DRAFT,
            'customer_name' => $data['customer_name'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'note' => $data['note'] ?? null,
            'created_by' => auth()->id(),
            'shift_id' => Shift::activeFor(auth()->id())?->id,
        ]);

        ActivityLogger::log(
            'order.create',
            'Tạo đơn mang về '.$order->code,
            [
                'order' => $order,
                'meta' => [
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
                'image' => $product->image,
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

        return view('order::pos.order', [
            'order' => $order->load(['items', 'table.area']),
            'orderPayload' => OrderPayload::make($order),
            'catalog' => $catalog,
            'categories' => $categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'transferTables' => $transferTables,
            'transferAreas' => $transferAreas,
        ]);
    }
}
