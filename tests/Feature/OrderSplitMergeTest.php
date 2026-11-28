<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Order\Models\DiningArea;
use App\Modules\Order\Models\DiningTable;
use App\Modules\Order\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Khoá các bất biến của tách/gộp đơn:
 *  - Không cho tách toàn bộ đơn (phải dùng chuyển bàn/gộp).
 *  - Tổng tiền hai đơn sau tách bằng tổng đơn gốc.
 *  - Dòng đã gửi bếp giữ nguyên sent_to_kitchen_at khi tách.
 *  - Gộp chuyển hết món, đóng đơn nguồn và trả bàn nguồn về trống.
 *
 * Giống các Feature test khác của dự án: chạy trên MySQL hiện hữu trong một
 * transaction rồi rollback; schema chưa đủ cho SQLite nên tự bỏ qua sqlite.
 */
class OrderSplitMergeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('OrderSplitMergeTest cần MySQL: schema hiện tại chưa có migration đầy đủ cho SQLite.');
        }
    }

    private function manager(): User
    {
        return User::create([
            'name' => 'Quản lý tách gộp',
            'username' => 'split_merge_'.uniqid(),
            'email' => uniqid().'@example.test',
            'password' => 'secret123',
            'role' => 'manager',
            'is_active' => true,
        ]);
    }

    private function makeTable(string $suffix = ''): DiningTable
    {
        $suffix = $suffix !== '' ? $suffix : substr(uniqid(), -5);

        $area = DiningArea::create([
            'name' => 'Khu tách gộp '.$suffix,
            'code' => 'TSA'.$suffix,
            'sort_order' => 901,
            'status' => DiningArea::STATUS_ACTIVE,
        ]);

        return DiningTable::create([
            'area_id' => $area->id,
            'table_code' => 'TST'.$suffix,
            'name' => 'Bàn tách gộp '.$suffix,
            'capacity' => 4,
            'status' => DiningTable::STATUS_AVAILABLE,
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    private function makeOrder(DiningTable $table, array $items, array $attributes = []): Order
    {
        $order = Order::createWithCode(array_merge([
            'type' => Order::TYPE_DINE_IN,
            'status' => Order::STATUS_DRAFT,
            'dining_table_id' => $table->id,
        ], $attributes));

        foreach ($items as $item) {
            $values = [
                'name' => $item['name'],
                'unit_price' => $item['unit_price'],
                'quantity' => $item['quantity'],
                'line_total' => $item['unit_price'] * $item['quantity'],
            ];

            if (isset($item['status'])) {
                $values['status'] = $item['status'];
            }

            if (isset($item['sent_to_kitchen_at'])) {
                $values['sent_to_kitchen_at'] = $item['sent_to_kitchen_at'];
            }

            $order->items()->create($values);
        }

        $order->recalculate()->save();

        return $order->fresh(['items']);
    }

    public function test_split_cannot_move_the_whole_order(): void
    {
        $table = $this->makeTable();
        $target = $this->makeTable();

        $order = $this->makeOrder($table, [
            ['name' => 'Trà sữa', 'unit_price' => 30000, 'quantity' => 2],
            ['name' => 'Bánh flan', 'unit_price' => 15000, 'quantity' => 1],
        ]);

        $response = $this->actingAs($this->manager())->postJson(route('order.split', $order), [
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'quantity' => (float) $item->quantity,
            ])->all(),
            'target_mode' => 'table',
            'dining_table_id' => $target->id,
        ]);

        $response->assertStatus(422);
        $this->assertSame(2, $order->fresh()->items()->count());
        $this->assertSame(0, Order::query()->where('split_from_order_id', $order->id)->count());
    }

    public function test_partial_split_keeps_total_and_sent_at(): void
    {
        $table = $this->makeTable();
        $target = $this->makeTable();

        $sentAt = now()->subMinutes(5)->startOfSecond();
        $order = $this->makeOrder($table, [
            ['name' => 'Trà sữa', 'unit_price' => 30000, 'quantity' => 2, 'status' => 'queued', 'sent_to_kitchen_at' => $sentAt],
            ['name' => 'Bánh flan', 'unit_price' => 15000, 'quantity' => 1],
        ]);

        $originalTotal = (float) $order->total;
        $this->assertSame(75000.0, $originalTotal);

        $sentItem = $order->items->firstWhere('name', 'Trà sữa');

        $response = $this->actingAs($this->manager())->postJson(route('order.split', $order), [
            'items' => [
                ['id' => $sentItem->id, 'quantity' => 1],
            ],
            'target_mode' => 'table',
            'dining_table_id' => $target->id,
        ]);

        $response->assertOk();
        $this->assertNotEmpty($response->json('target_kitchen_ticket_url'));

        $source = $order->fresh(['items']);
        $split = Order::query()->where('split_from_order_id', $order->id)->firstOrFail();

        $this->assertSame($source->total + $split->total, 75000.0);

        // Dòng gốc còn 1 phần, dòng tách sang giữ nguyên mốc đã gửi bếp.
        $remaining = $source->items()->where('name', 'Trà sữa')->firstOrFail();
        $moved = $split->items()->where('name', 'Trà sữa')->firstOrFail();

        $this->assertSame(1.0, (float) $remaining->quantity);
        $this->assertSame(1.0, (float) $moved->quantity);
        $this->assertNotNull($moved->sent_to_kitchen_at);
        $this->assertSame($sentAt->timestamp, $moved->sent_to_kitchen_at->timestamp);

        $this->assertSame(
            DiningTable::STATUS_OCCUPIED,
            $target->fresh()->status,
        );
    }

    public function test_split_moves_a_whole_line_without_losing_sent_at(): void
    {
        $table = $this->makeTable();
        $target = $this->makeTable();

        $sentAt = now()->subMinutes(3)->startOfSecond();
        $order = $this->makeOrder($table, [
            ['name' => 'Trà sữa', 'unit_price' => 30000, 'quantity' => 2],
            ['name' => 'Bánh flan', 'unit_price' => 15000, 'quantity' => 1, 'status' => 'queued', 'sent_to_kitchen_at' => $sentAt],
        ]);

        $flan = $order->items->firstWhere('name', 'Bánh flan');

        $this->actingAs($this->manager())->postJson(route('order.split', $order), [
            'items' => [
                ['id' => $flan->id, 'quantity' => 1],
            ],
            'target_mode' => 'table',
            'dining_table_id' => $target->id,
        ])->assertOk();

        $split = Order::query()->where('split_from_order_id', $order->id)->firstOrFail();
        $moved = $split->items()->where('name', 'Bánh flan')->firstOrFail();

        $this->assertSame($sentAt->timestamp, $moved->sent_to_kitchen_at->timestamp);
        $this->assertSame(75000.0, (float) $order->fresh()->total + (float) $split->total);
    }

    public function test_merge_moves_all_items_and_releases_source_table(): void
    {
        $targetTable = $this->makeTable();
        $sourceTable = $this->makeTable();

        $target = $this->makeOrder($targetTable, [
            ['name' => 'Trà sữa', 'unit_price' => 30000, 'quantity' => 1],
        ]);

        $source = $this->makeOrder($sourceTable, [
            ['name' => 'Bánh flan', 'unit_price' => 15000, 'quantity' => 2],
            ['name' => 'Cà phê', 'unit_price' => 20000, 'quantity' => 1],
        ]);

        $combinedTotal = (float) $target->total + (float) $source->total;
        $sourceTable->update(['status' => DiningTable::STATUS_OCCUPIED]);

        $this->actingAs($this->manager())->postJson(route('order.merge', $target), [
            'source_order_id' => $source->id,
        ])->assertOk();

        $target = $target->fresh(['items']);
        $source = $source->fresh();

        $this->assertSame(Order::STATUS_MERGED, $source->status);
        $this->assertSame($target->id, (int) $source->merged_into_order_id);
        $this->assertSame(0, $source->items()->count());
        $this->assertSame(3, $target->items()->count());
        $this->assertSame($combinedTotal, (float) $target->total);
        $this->assertSame(DiningTable::STATUS_AVAILABLE, $sourceTable->fresh()->status);
    }

    public function test_merging_multiple_sources_sequentially_keeps_combined_total(): void
    {
        $targetTable = $this->makeTable();
        $sourceTableA = $this->makeTable();
        $sourceTableB = $this->makeTable();

        $target = $this->makeOrder($targetTable, [
            ['name' => 'Trà sữa', 'unit_price' => 30000, 'quantity' => 1],
        ]);
        $sourceA = $this->makeOrder($sourceTableA, [
            ['name' => 'Bánh flan', 'unit_price' => 15000, 'quantity' => 2],
        ]);
        $sourceB = $this->makeOrder($sourceTableB, [
            ['name' => 'Cà phê', 'unit_price' => 20000, 'quantity' => 1],
        ]);

        $combinedTotal = (float) $target->total + (float) $sourceA->total + (float) $sourceB->total;
        $manager = $this->manager();

        foreach ([$sourceA, $sourceB] as $source) {
            $this->actingAs($manager)->postJson(route('order.merge', $target), [
                'source_order_id' => $source->id,
            ])->assertOk();
        }

        $this->assertSame(4.0, (float) $target->fresh()->items()->sum('quantity'));
        $this->assertSame($combinedTotal, (float) $target->fresh()->total);
        $this->assertSame(Order::STATUS_MERGED, $sourceA->fresh()->status);
        $this->assertSame(Order::STATUS_MERGED, $sourceB->fresh()->status);
        $this->assertSame(DiningTable::STATUS_AVAILABLE, $sourceTableA->fresh()->status);
        $this->assertSame(DiningTable::STATUS_AVAILABLE, $sourceTableB->fresh()->status);
    }

    public function test_split_evenly_in_three_parts_keeps_total(): void
    {
        $table = $this->makeTable();
        $targetA = $this->makeTable();
        $targetB = $this->makeTable();

        $order = $this->makeOrder($table, [
            ['name' => 'Trà sữa', 'unit_price' => 30000, 'quantity' => 3],
            ['name' => 'Bánh flan', 'unit_price' => 15000, 'quantity' => 3],
        ]);

        $originalTotal = (float) $order->total;
        $manager = $this->manager();

        // Chia đều 3 phần: 2 đơn mới mỗi đơn 1/3 số lượng từng dòng.
        foreach ([$targetA, $targetB] as $target) {
            $this->actingAs($manager)->postJson(route('order.split', $order), [
                'items' => [
                    ['id' => $order->items->firstWhere('name', 'Trà sữa')->id, 'quantity' => 1],
                    ['id' => $order->items->firstWhere('name', 'Bánh flan')->id, 'quantity' => 1],
                ],
                'target_mode' => 'table',
                'dining_table_id' => $target->id,
            ])->assertOk();
        }

        $source = $order->fresh();
        $splitTotal = Order::query()->where('split_from_order_id', $order->id)->sum('total');

        $this->assertSame($originalTotal, (float) $source->total + (float) $splitTotal);
        $this->assertSame(1.0, (float) $source->items()->where('name', 'Trà sữa')->firstOrFail()->quantity);
        $this->assertSame(2, Order::query()->where('split_from_order_id', $order->id)->count());
    }
}
