<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Order\Support\VietQr;
use App\Modules\Setting\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Mã VietQR in trên hoá đơn đã thanh toán: payload đúng chuẩn NAPAS 247 / EMVCo,
 * cấu hình ngân hàng thụ hưởng ở /admin/settings và bill chỉ in mã khi đơn đã thu tiền.
 *
 * Chạy trên MySQL hiện hữu trong một transaction rồi rollback.
 */
class VietQrReceiptTest extends TestCase
{
    use DatabaseTransactions;

    /** Mẫu do api.vietqr.io/v2/generate trả về: BIN 970415, STK 0011001932418, 120.000đ, nội dung POS-261226-0001. */
    private const SAMPLE_DYNAMIC = '00020101021238570010A00000072701270006970415011300110019324180208QRIBFTTA530370454061200005802VN62170813POS26122600016304CCC3';

    /** Mẫu QR tĩnh (không số tiền): BIN 970436, STK 0011001932418. */
    private const SAMPLE_STATIC = '00020101021138570010A00000072701270006970436011300110019324180208QRIBFTTA53037045802VN6304E0BB';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('VietQrReceiptTest cần MySQL: schema hiện tại chưa có migration đầy đủ cho SQLite.');
        }

        Settings::flush();

        // Mỗi test bắt đầu từ trạng thái chưa cấu hình ngân hàng (DB dev có thể đang có
        // cấu hình thật của cửa hàng); thay đổi nằm trong transaction nên tự rollback.
        Settings::put([
            'vietqr_bank_bin' => null,
            'vietqr_account_no' => null,
            'vietqr_account_name' => null,
            'vietqr_enabled' => null,
        ]);
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin vietqr test',
            'username' => 'admin_'.uniqid(),
            'email' => uniqid().'@example.test',
            'password' => 'secret123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    private function completedOrder(float $total): Order
    {
        $order = Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'status' => Order::STATUS_COMPLETED,
            'subtotal' => $total,
            'total' => $total,
            'payment_method' => 'transfer',
            'paid_amount' => $total,
            'checked_out_at' => now(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'name' => 'Trà sữa vietqr test',
            'unit_price' => $total,
            'quantity' => 1,
            'line_total' => $total,
        ]);

        return $order;
    }

    private function openOrder(float $total): Order
    {
        $order = Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'status' => Order::STATUS_DRAFT,
            'subtotal' => $total,
            'total' => $total,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'name' => 'Trà sữa vietqr test',
            'unit_price' => $total,
            'quantity' => 1,
            'line_total' => $total,
        ]);

        return $order;
    }

    private function configureBank(): void
    {
        Settings::put([
            'vietqr_bank_bin' => '970415',
            'vietqr_account_no' => '0011001932418',
            'vietqr_account_name' => 'NGUYEN VAN A',
        ]);
    }

    public function test_payload_matches_vietqr_reference_samples(): void
    {
        // QR động: có số tiền, kèm nội dung chuyển khoản.
        $this->assertSame(
            self::SAMPLE_DYNAMIC,
            VietQr::payload(120000, '970415', '0011001932418', 'POS-261226-0001'),
        );

        // QR tĩnh: không số tiền, không nội dung.
        $this->assertSame(
            self::SAMPLE_STATIC,
            VietQr::payload(0, '970436', '0011001932418'),
        );

        // CRC tính trên toàn bộ chuỗi kể cả "6304".
        $this->assertSame('CCC3', VietQr::crc16(substr(self::SAMPLE_DYNAMIC, 0, -4)));

        // Dữ liệu không hợp lệ thì không dựng mã.
        $this->assertNull(VietQr::payload(50000, '97043', '0011001932418'));
        $this->assertNull(VietQr::payload(50000, '970436', ''));
    }

    public function test_completed_bill_prints_vietqr_with_exact_amount(): void
    {
        $this->configureBank();
        $order = $this->completedOrder(120000);

        $payload = VietQr::payload(120000, '970415', '0011001932418', $order->code);

        $this->actingAs($this->admin())
            ->get(route('order.receipt', $order))
            ->assertOk()
            ->assertSee('Quét mã VietQR để chuyển khoản', false)
            ->assertSee('data-vietqr="'.$payload.'"', false)
            ->assertSee('VietinBank · 970415', false)
            ->assertSee('0011001932418', false)
            ->assertSee('NGUYEN VAN A', false)
            ->assertSee('120.000đ', false)
            ->assertSee('assets/js/qrcode.js', false);
    }

    public function test_public_bill_link_also_carries_vietqr(): void
    {
        $this->configureBank();
        $order = $this->completedOrder(45000);

        $url = URL::temporarySignedRoute('order.receipt.public', now()->addDay(), ['order' => $order]);

        $this->get($url)
            ->assertOk()
            ->assertSee('data-vietqr="'.VietQr::payload(45000, '970415', '0011001932418', $order->code).'"', false);
    }

    public function test_prebill_and_refunded_bills_do_not_carry_vietqr(): void
    {
        $this->configureBank();
        $admin = $this->admin();

        $draft = Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'status' => Order::STATUS_DRAFT,
            'subtotal' => 50000,
            'total' => 50000,
        ]);

        $this->actingAs($admin)
            ->get(route('order.receipt', $draft))
            ->assertOk()
            ->assertSee('Phiếu tạm tính', false)
            ->assertDontSee('data-vietqr', false);

        $refunded = $this->completedOrder(50000);
        $refunded->update([
            'status' => Order::STATUS_REFUNDED,
            'refunded_amount' => 50000,
            'refunded_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('order.receipt', $refunded))
            ->assertOk()
            ->assertDontSee('data-vietqr', false);
    }

    public function test_no_vietqr_when_bank_missing_or_feature_turned_off(): void
    {
        $admin = $this->admin();
        $order = $this->completedOrder(50000);

        // Chưa điền thông tin ngân hàng.
        $this->actingAs($admin)
            ->get(route('order.receipt', $order))
            ->assertOk()
            ->assertDontSee('data-vietqr', false);

        // Đã điền nhưng tắt in mã.
        $this->configureBank();
        Settings::put(['vietqr_enabled' => '0']);

        $this->actingAs($admin)
            ->get(route('order.receipt', $order))
            ->assertOk()
            ->assertDontSee('data-vietqr', false);
    }

    public function test_settings_page_lists_vietqr_fields(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.settings.index', ['g' => 'sales']))
            ->assertOk()
            ->assertSee('Bật mã VietQR chuyển khoản', false)
            ->assertSee('Mã BIN ngân hàng thụ hưởng', false)
            ->assertSee('Số tài khoản thụ hưởng', false)
            ->assertSee('Tên chủ tài khoản thụ hưởng', false);
    }

    public function test_admin_saves_vietqr_settings_and_input_is_normalised(): void
    {
        $this->actingAs($this->admin())
            ->put(route('admin.settings.update', ['group' => 'sales']), [
                'vietqr_enabled' => '1',
                'vietqr_bank_bin' => '970 436',
                'vietqr_account_no' => ' 0011 0019 32418 ',
                'vietqr_account_name' => 'nguyễn văn ánh',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('970436', setting('vietqr_bank_bin'));
        $this->assertSame('0011001932418', setting('vietqr_account_no'));
        $this->assertSame('NGUYEN VAN ANH', setting('vietqr_account_name'));
    }

    public function test_payment_popup_gets_live_vietqr_config(): void
    {
        $admin = $this->admin();
        $order = $this->openOrder(30000);

        // Chưa cấu hình ngân hàng: popup dùng ảnh QR tĩnh như cũ, không nạp script VietQR.
        $this->actingAs($admin)
            ->get(route('order.edit', $order))
            ->assertOk()
            ->assertSee('"vietqr":null', false)
            ->assertDontSee('assets/js/vietqr.js', false);

        // Đã cấu hình: popup nhận thông tin ngân hàng + nạp bộ vẽ mã động.
        $this->configureBank();

        $this->actingAs($admin)
            ->get(route('order.edit', $order))
            ->assertOk()
            ->assertSee('"bin":"970415"', false)
            ->assertSee('"bank_name":"VietinBank"', false)
            ->assertSee('"account_no":"0011001932418"', false)
            ->assertSee('"account_name":"NGUYEN VAN A"', false)
            ->assertSee('assets/js/qrcode.js', false)
            ->assertSee('assets/js/vietqr.js', false)
            ->assertSee('renderVietQr($el)', false);
    }

    public function test_bank_bin_must_be_six_digits(): void
    {
        $this->actingAs($this->admin())
            ->put(route('admin.settings.update', ['group' => 'sales']), [
                'vietqr_bank_bin' => '97043',
            ])
            ->assertSessionHasErrors('vietqr_bank_bin');

        $this->assertDatabaseMissing('settings', ['key' => 'vietqr_bank_bin']);
    }
}
