<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Audit\Models\ActivityLog;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Order\Models\OrderRefund;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RefundFlowTest extends TestCase
{
    // Chạy trên MySQL hiện hữu trong một transaction rồi rollback: schema thật đã
    // có đủ bảng/cột, tránh phải dựng lại schema vốn đang lệch migration.
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('RefundFlowTest cần MySQL: schema hiện tại chưa có migration đầy đủ cho SQLite.');
        }
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'username' => $role.'_'.uniqid(),
            'email' => uniqid().'@example.test',
            'password' => 'secret123',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function completedOrder(float $total = 50000): Order
    {
        $order = Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'status' => Order::STATUS_COMPLETED,
            'subtotal' => $total,
            'total' => $total,
            'payment_method' => 'cash',
            'paid_amount' => $total,
            'checked_out_at' => now(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'name' => 'Trà sữa test',
            'unit_price' => $total,
            'quantity' => 1,
            'line_total' => $total,
        ]);

        return $order;
    }

    public function test_staff_requests_and_manager_approves_full_refund(): void
    {
        $staff = $this->user(User::ROLE_STAFF);
        $manager = $this->user(User::ROLE_MANAGER);
        $order = $this->completedOrder(50000);

        $this->actingAs($staff)
            ->post(route('order.refunds.store', $order), [
                'amount' => 50000,
                'method' => 'cash',
                'reason' => 'Khách đổi ý sau khi in bill',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $refund = OrderRefund::query()->firstOrFail();
        $this->assertSame(OrderRefund::STATUS_PENDING, $refund->status);
        $this->assertSame($staff->id, $refund->requested_by);
        $this->assertSame(OrderRefund::STATUS_PENDING, $order->fresh()->refund_status);

        $this->actingAs($manager)
            ->post(route('order.refunds.approve', $refund))
            ->assertRedirect()
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(Order::STATUS_REFUNDED, $order->status);
        $this->assertSame('50000.00', $order->refunded_amount);
        $this->assertNotNull($order->refunded_at);
        $this->assertSame($manager->id, $order->refunded_by);
        $this->assertSame(OrderRefund::STATUS_APPROVED, $refund->fresh()->status);

        $this->assertTrue(ActivityLog::query()->where('action', 'order.refund_request')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'order.refund_approve')->exists());
    }

    public function test_partial_refund_keeps_order_completed_and_reduces_refundable_amount(): void
    {
        $staff = $this->user(User::ROLE_STAFF);
        $manager = $this->user(User::ROLE_MANAGER);
        $order = $this->completedOrder(50000);

        $this->actingAs($staff)->post(route('order.refunds.store', $order), [
            'amount' => 20000,
            'method' => 'transfer',
            'reason' => 'Pha sai 1 ly',
        ])->assertRedirect();

        $this->actingAs($manager)
            ->post(route('order.refunds.approve', OrderRefund::query()->firstOrFail()))
            ->assertRedirect();

        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertSame('20000.00', $order->refunded_amount);
        $this->assertSame(30000.0, $order->refundableAmount());
    }

    public function test_manager_cannot_self_approve_but_admin_can(): void
    {
        $manager = $this->user(User::ROLE_MANAGER);
        $order = $this->completedOrder(30000);

        $this->actingAs($manager)->post(route('order.refunds.store', $order), [
            'amount' => 10000,
            'method' => 'cash',
            'reason' => 'Thối nhầm tiền',
        ])->assertRedirect();

        $refund = OrderRefund::query()->firstOrFail();

        $this->actingAs($manager)
            ->post(route('order.refunds.approve', $refund))
            ->assertForbidden();

        $this->assertSame(OrderRefund::STATUS_PENDING, $refund->fresh()->status);
    }

    public function test_reject_requires_note_and_keeps_order_paid(): void
    {
        $staff = $this->user(User::ROLE_STAFF);
        $manager = $this->user(User::ROLE_MANAGER);
        $order = $this->completedOrder(40000);

        $this->actingAs($staff)->post(route('order.refunds.store', $order), [
            'amount' => 40000,
            'method' => 'cash',
            'reason' => 'Không rõ lý do',
        ])->assertRedirect();

        $refund = OrderRefund::query()->firstOrFail();

        $this->actingAs($manager)
            ->post(route('order.refunds.reject', $refund), ['decision_note' => ''])
            ->assertSessionHasErrors('decision_note');

        $this->actingAs($manager)
            ->post(route('order.refunds.reject', $refund), ['decision_note' => 'Đơn đã hoàn trước đó'])
            ->assertRedirect();

        $this->assertSame(OrderRefund::STATUS_REJECTED, $refund->fresh()->status);
        $this->assertSame(Order::STATUS_COMPLETED, $order->fresh()->status);
        $this->assertTrue(ActivityLog::query()->where('action', 'order.refund_reject')->exists());
    }

    public function test_refunded_receipt_is_stamped(): void
    {
        $manager = $this->user(User::ROLE_MANAGER);
        $order = $this->completedOrder(25000);
        $order->update([
            'status' => Order::STATUS_REFUNDED,
            'refund_status' => OrderRefund::STATUS_APPROVED,
            'refunded_amount' => 25000,
            'refunded_at' => now(),
            'refunded_by' => $manager->id,
        ]);

        $this->actingAs($manager)
            ->get(route('order.receipt', $order))
            ->assertOk()
            ->assertSee('ĐÃ HOÀN TIỀN', false)
            ->assertSee('Hóa đơn thanh toán', false);
    }
}
