<?php

namespace Tests\Feature;

use App\Modules\Order\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Khoá cách áp VAT vào đơn hàng theo cấu hình Cài đặt → Thuế & phí:
 *  - Bật VAT + giá đã bao gồm: total giữ nguyên, tách vat_amount.
 *  - Bật VAT + giá chưa bao gồm: cộng vat_amount vào total.
 *  - Tắt VAT hoặc thuế suất 0: không có thuế.
 *
 * Chạy trên MySQL hiện hữu trong transaction rồi rollback (giống các Feature test khác).
 */
class OrderVatTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('OrderVatTest cần MySQL: schema hiện tại chưa có migration đầy đủ cho SQLite.');
        }
    }

    private function makeOrder(): Order
    {
        $order = Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'status' => Order::STATUS_DRAFT,
            'source' => Order::SOURCE_POS,
        ]);

        $order->items()->create(['name' => 'Trà sữa', 'unit_price' => 50000, 'quantity' => 2, 'line_total' => 100000]);
        $order->items()->create(['name' => 'Bánh', 'unit_price' => 20000, 'quantity' => 1, 'line_total' => 20000]);

        return $order;
    }

    public function test_vat_included_in_prices_keeps_total_and_splits_tax(): void
    {
        config(['pos.vat.enabled' => true, 'pos.vat.rate' => 8, 'pos.vat.included' => true]);

        $order = $this->makeOrder()->recalculate();

        $this->assertSame(120000.0, (float) $order->total);
        $this->assertSame(8.0, (float) $order->vat_rate);
        $this->assertTrue((bool) $order->vat_included);
        $this->assertSame(8889.0, (float) $order->vat_amount);
        $this->assertSame('VAT 8%', $order->vat_label);
    }

    public function test_vat_excluded_is_added_on_top_of_total(): void
    {
        config(['pos.vat.enabled' => true, 'pos.vat.rate' => 8, 'pos.vat.included' => false]);

        $order = $this->makeOrder()->recalculate();

        $this->assertSame(9600.0, (float) $order->vat_amount);
        $this->assertSame(129600.0, (float) $order->total);
        $this->assertFalse((bool) $order->vat_included);
    }

    public function test_vat_is_computed_after_discounts(): void
    {
        config(['pos.vat.enabled' => true, 'pos.vat.rate' => 10, 'pos.vat.included' => false]);

        $order = $this->makeOrder();
        $order->discount_amount = 20000;
        $order->recalculate();

        $this->assertSame(10000.0, (float) $order->vat_amount);
        $this->assertSame(110000.0, (float) $order->total);
    }

    public function test_vat_disabled_leaves_totals_untouched(): void
    {
        config(['pos.vat.enabled' => false]);

        $order = $this->makeOrder()->recalculate();

        $this->assertSame(0.0, (float) $order->vat_rate);
        $this->assertSame(0.0, (float) $order->vat_amount);
        $this->assertFalse((bool) $order->vat_included);
        $this->assertSame(120000.0, (float) $order->total);
    }
}
