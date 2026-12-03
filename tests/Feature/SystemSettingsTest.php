<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Product\Support\ImageStore;
use App\Modules\Setting\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cấu hình hệ thống (/admin/settings): phân quyền, lưu giá trị, chuẩn hoá
 * số tiền/% và khôi phục mặc định.
 *
 * Chạy trên MySQL hiện hữu trong một transaction rồi rollback.
 */
class SystemSettingsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SystemSettingsTest cần MySQL: schema hiện tại chưa có migration đầy đủ cho SQLite.');
        }

        Settings::flush();
    }

    private function account(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' settings test',
            'username' => $role.'_'.uniqid(),
            'email' => uniqid().'@example.test',
            'password' => 'secret123',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_open_settings_screen(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Cấu hình hệ thống')
            ->assertSee('Cửa hàng')
            ->assertSee('Hoá đơn &amp; máy in', false);

        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['g' => 'loyalty']))
            ->assertOk()
            ->assertSee('Tích điểm')
            ->assertSee('Số tiền để được 1 điểm');
    }

    public function test_only_admin_can_manage_settings(): void
    {
        foreach ([User::ROLE_MANAGER, User::ROLE_STAFF] as $role) {
            $user = $this->account($role);

            $this->actingAs($user)->get(route('admin.settings.index'))->assertForbidden();
            $this->actingAs($user)
                ->put(route('admin.settings.update', ['group' => 'store']), ['store_name' => 'X'])
                ->assertForbidden();
            $this->actingAs($user)
                ->post(route('admin.settings.reset', ['group' => 'store']))
                ->assertForbidden();
        }

        // Tài khoản bếp bị đẩy về màn hình pha chế (fail-closed của RestrictKitchenDevice).
        $kitchen = $this->account(User::ROLE_KITCHEN);
        $this->actingAs($kitchen)
            ->get(route('admin.settings.index'))
            ->assertRedirect(route('order.kitchen.index'));
    }

    public function test_admin_can_save_store_group_and_it_reaches_config(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $response = $this->actingAs($admin)->put(route('admin.settings.update', ['group' => 'store']), [
            'store_name' => 'Trà Sữa Kiểm Thử',
            'store_legal_name' => 'Công ty TNHH Kiểm Thử',
            'store_tax_code' => '0312345678',
            'store_phone' => '0901234567',
            'store_email' => 'hello@example.test',
            'store_address' => '12 Nguyễn Trãi, Q.1',
            'store_website' => 'https://example.test',
            'store_open_time' => '08:00',
            'store_close_time' => '22:00',
            'store_timezone' => 'Asia/Ho_Chi_Minh',
            'store_currency' => 'VND',
        ]);

        $response->assertRedirect(route('admin.settings.index', ['g' => 'store']));
        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('settings', [
            'key' => 'store_name',
            'value' => 'Trà Sữa Kiểm Thử',
            'group_key' => 'store',
        ]);

        $this->assertSame('Trà Sữa Kiểm Thử', setting('store_name'));
        $this->assertSame('0901234567', setting('store_phone'));

        Settings::applyToConfig();
        $this->assertSame('Trà Sữa Kiểm Thử', config('pos.store_name'));
        $this->assertSame('12 Nguyễn Trãi, Q.1', config('pos.store_address'));
    }

    public function test_money_and_percent_input_are_normalised(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->put(route('admin.settings.update', ['group' => 'sales']), [
            'discount_staff_limit_amount' => '25.000',
            'discount_staff_limit_percent' => '7,5',
            'cancel_staff_allowed' => '1',
            'pos_items_per_page' => '32',
            'pos_idle_timeout_minutes' => '0',
            'pos_default_channel' => 'takeaway',
            'pos_cash_denominations' => '1000,2000,5000',
        ])->assertSessionHasNoErrors();

        $this->assertSame('25000', setting('discount_staff_limit_amount'));
        $this->assertSame('7.5', setting('discount_staff_limit_percent'));
        $this->assertNull(setting('require_customer_phone'));

        Settings::applyToConfig();
        $this->assertSame(25000, config('pos.discount_staff_limit_amount'));
        $this->assertSame(7.5, config('pos.discount_staff_limit_percent'));
        $this->assertTrue(config('pos.cancel_staff_allowed'));
    }

    public function test_invalid_percent_is_rejected(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)
            ->put(route('admin.settings.update', ['group' => 'tax']), [
                'vat_rate' => '150',
            ])
            ->assertSessionHasErrors('vat_rate');

        $this->assertDatabaseMissing('settings', ['key' => 'vat_rate']);
    }

    public function test_saving_again_without_changes_does_not_duplicate_activity_log(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $label = 'Phí '.uniqid();

        $payload = ['service_charge_label' => $label];

        $this->actingAs($admin)
            ->put(route('admin.settings.update', ['group' => 'tax']), $payload)
            ->assertSessionHasNoErrors();

        // Bấm Lưu lần nữa với dữ liệu y hệt: không được sinh thêm bản ghi nhật ký.
        $this->actingAs($admin)
            ->put(route('admin.settings.update', ['group' => 'tax']), $payload)
            ->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('activity_logs')
            ->where('action', 'settings.update')
            ->where('user_id', $admin->id)
            ->count());
    }

    public function test_reset_restores_defaults_and_removes_logo(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->put(route('admin.settings.update', ['group' => 'store']), [
            'store_name' => 'Tên Tạm',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('settings', ['key' => 'store_name', 'value' => 'Tên Tạm']);

        $this->actingAs($admin)
            ->post(route('admin.settings.reset', ['group' => 'store']))
            ->assertRedirect(route('admin.settings.index', ['g' => 'store']));

        $this->assertDatabaseMissing('settings', ['group_key' => 'store']);
        $this->assertSame('Siêu Thị Trà Sữa', Settings::valueOf('store_name'));
        $this->assertNull(setting('store_name'));
    }

    public function test_theme_group_lists_all_modes_and_saves_to_config(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['g' => 'theme']))
            ->assertOk()
            ->assertSee('Giao diện POS')
            ->assertSee('Hồng đào')
            ->assertSee('Matcha');

        $this->actingAs($admin)->put(route('admin.settings.update', ['group' => 'theme']), [
            'pos_theme' => 'matcha',
            'pos_theme_allow_switch' => '0',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('settings', ['key' => 'pos_theme', 'value' => 'matcha']);

        Settings::applyToConfig();
        $this->assertSame('matcha', config('pos.theme'));
        $this->assertFalse(config('pos.theme_allow_switch'));

        // Trang POS nhận đúng giao diện từ cấu hình và ẩn nút tự đổi giao diện.
        $this->actingAs($admin)
            ->get(route('admin.settings.index', ['g' => 'theme']))
            ->assertOk()
            ->assertSee('data-pos-ui="matcha"', false)
            ->assertDontSee('id="posViewBtn"', false);
    }

    public function test_admin_can_upload_branding_logo(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->put(route('admin.settings.update', ['group' => 'store']), [
            'store_name' => 'Logo Test',
            'store_logo' => UploadedFile::fake()->image('logo.png', 200, 120),
        ])->assertSessionHasNoErrors();

        $stored = setting('store_logo');

        $this->assertNotNull($stored);
        $this->assertStringStartsWith('settings/', $stored);
        $this->assertNotNull(ImageStore::absolutePath($stored));
        $this->assertNotNull(setting_image_url('store_logo'));

        ImageStore::delete($stored);
    }
}
