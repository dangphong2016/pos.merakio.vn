<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Order\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kênh bán của đơn: offline (tại bàn / khách ghé mua) và online (app giao đồ ăn).
 */
class OrderChannelTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('OrderChannelTest cần MySQL: schema hiện tại chưa có migration đầy đủ cho SQLite.');
        }
    }

    private function manager(): User
    {
        return User::create([
            'name' => 'Quản lý',
            'username' => 'manager_'.uniqid(),
            'email' => uniqid().'@example.test',
            'password' => 'secret123',
            'role' => 'manager',
            'is_active' => true,
        ]);
    }

    public function test_takeaway_without_channel_defaults_to_offline_walk_in(): void
    {
        $order = Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'status' => Order::STATUS_DRAFT,
        ]);

        $this->assertSame(Order::CHANNEL_TAKEAWAY, $order->channel);
        $this->assertSame(Order::CHANNEL_TYPE_OFFLINE, $order->channel_type);
        $this->assertFalse($order->isOnlineOrder());
    }

    public function test_dine_in_order_defaults_to_offline(): void
    {
        $order = Order::createWithCode([
            'type' => Order::TYPE_DINE_IN,
            'status' => Order::STATUS_DRAFT,
        ]);

        $this->assertSame(Order::CHANNEL_DINE_IN, $order->channel);
        $this->assertSame(Order::CHANNEL_TYPE_OFFLINE, $order->channel_type);
    }

    public function test_takeaway_from_food_app_is_grouped_as_online(): void
    {
        $response = $this->actingAs($this->manager())->post(route('order.takeaway.store'), [
            'channel' => Order::CHANNEL_GRABFOOD,
            'customer_name' => 'Khách Grab',
        ]);

        $order = Order::query()->latest('id')->firstOrFail();

        $response->assertRedirect(route('order.edit', $order));
        $this->assertSame(Order::CHANNEL_GRABFOOD, $order->channel);
        $this->assertSame(Order::CHANNEL_TYPE_ONLINE, $order->channel_type);
        $this->assertTrue($order->isOnlineOrder());
        $this->assertSame('GrabFood', $order->channel_label);
    }

    public function test_takeaway_rejects_a_dine_in_channel(): void
    {
        $before = Order::query()->count();

        $response = $this->actingAs($this->manager())->post(route('order.takeaway.store'), [
            'channel' => Order::CHANNEL_DINE_IN,
        ]);

        $response->assertSessionHasErrors('channel');
        $this->assertSame($before, Order::query()->count());
    }

    public function test_changing_channel_keeps_channel_type_in_sync(): void
    {
        $order = Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'status' => Order::STATUS_DRAFT,
        ]);

        $order->update(['channel' => Order::CHANNEL_SHOPEEFOOD]);

        $this->assertSame(Order::CHANNEL_TYPE_ONLINE, $order->fresh()->channel_type);
    }

    public function test_online_and_offline_scopes_split_orders(): void
    {
        $walkIn = Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'channel' => Order::CHANNEL_TAKEAWAY,
            'status' => Order::STATUS_COMPLETED,
            'total' => 30000,
            'checked_out_at' => now(),
        ]);

        $appOrder = Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'channel' => Order::CHANNEL_BEFOOD,
            'status' => Order::STATUS_COMPLETED,
            'total' => 45000,
            'checked_out_at' => now(),
        ]);

        $ids = [$walkIn->id, $appOrder->id];

        $this->assertSame([$appOrder->id], Order::query()->whereKey($ids)->online()->pluck('id')->all());
        $this->assertSame([$walkIn->id], Order::query()->whereKey($ids)->offline()->pluck('id')->all());
        $this->assertSame(45000.0, (float) Order::query()->whereKey($ids)->online()->sum('total'));
    }
}
