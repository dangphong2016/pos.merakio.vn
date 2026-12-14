<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Order\Models\Product;
use App\Modules\Order\Models\ProductCategory;
use App\Modules\Order\Models\ProductVariant;
use App\Modules\Order\Support\CatalogHealth;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cảnh báo thực đơn trống trên POS: nếu toàn bộ danh mục hoặc toàn bộ sản phẩm
 * bị tắt (hoặc không còn biến thể/giá bán) thì board phải báo cho nhân viên.
 *
 * Chạy trên MySQL hiện hữu trong transaction rồi rollback.
 */
class CatalogHealthTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('CatalogHealthTest cần MySQL: schema hiện tại chưa có migration đầy đủ cho SQLite.');
        }
    }

    private function actingAsRole(string $role): void
    {
        $user = new User(['role' => $role]);
        $this->actingAs($user);
    }

    public function test_healthy_catalog_has_no_warning(): void
    {
        ProductCategory::query()->update(['is_active' => true]);
        Product::query()->update(['is_active' => true]);
        ProductVariant::query()->update(['is_active' => true]);

        $health = CatalogHealth::check();

        $this->assertTrue($health['ok'], 'Catalog đang bán bình thường thì không được cảnh báo.');
        $this->assertNull($health['reason']);
    }

    public function test_all_categories_disabled_is_reported(): void
    {
        $this->actingAsRole(User::ROLE_ADMIN);

        ProductCategory::query()->update(['is_active' => false]);

        $health = CatalogHealth::check();

        $this->assertFalse($health['ok']);
        $this->assertSame('categories_off', $health['reason']);
        $this->assertStringContainsString('danh mục', $health['title']);
        $this->assertTrue($health['can_fix'], 'Admin phải thấy nút mở quản lý danh mục.');
        $this->assertStringContainsString('admin/products/categories', (string) $health['fix_url']);
    }

    public function test_all_products_disabled_is_reported(): void
    {
        $this->actingAsRole(User::ROLE_ADMIN);

        ProductCategory::query()->update(['is_active' => true]);
        Product::query()->update(['is_active' => false]);

        $health = CatalogHealth::check();

        $this->assertFalse($health['ok']);
        $this->assertSame('products_off', $health['reason']);
        $this->assertStringContainsString('sản phẩm', $health['title']);
        $this->assertStringContainsString('admin/products', (string) $health['fix_url']);
    }

    public function test_active_products_in_disabled_categories_are_reported(): void
    {
        ProductCategory::query()->update(['is_active' => false]);
        Product::query()->update(['is_active' => true]);

        // Có một danh mục đang bật nhưng trống, còn sản phẩm đang bật đều nằm
        // trong danh mục đã tắt -> menu vẫn trống nhưng lý do là "ẩn theo danh mục".
        ProductCategory::query()->create([
            'code' => 'KVTEST',
            'name' => 'Danh mục trống (test)',
            'sort_order' => 999,
            'is_active' => true,
        ]);

        $health = CatalogHealth::check();

        $this->assertFalse($health['ok']);
        $this->assertSame('products_hidden', $health['reason']);
        $this->assertGreaterThan(0, $health['counts']['products_active']);
    }

    public function test_products_without_active_variant_are_reported(): void
    {
        ProductCategory::query()->update(['is_active' => true]);
        Product::query()->update(['is_active' => true]);
        ProductVariant::query()->update(['is_active' => false]);

        $health = CatalogHealth::check();

        $this->assertFalse($health['ok']);
        $this->assertSame('no_price', $health['reason']);
        $this->assertStringContainsString('giá bán', $health['title']);
    }

    public function test_staff_does_not_get_admin_fix_link(): void
    {
        $this->actingAsRole(User::ROLE_STAFF);

        ProductCategory::query()->update(['is_active' => false]);

        $health = CatalogHealth::check();

        $this->assertFalse($health['ok']);
        $this->assertFalse($health['can_fix'], 'Nhân viên không được thấy link vào trang quản trị.');
        $this->assertNull($health['fix_url']);
    }

    public function test_admin_products_page_shows_catalog_warning(): void
    {
        $this->actingAsRole(User::ROLE_ADMIN);

        ProductCategory::query()->update(['is_active' => false]);

        $response = $this->get('/admin/products');

        $response->assertOk();
        $response->assertSee('Thực đơn POS đang trống');
        $response->assertSee('Mở quản lý danh mục');
        $response->assertSee('Menu POS: 0 món');
    }

    public function test_admin_categories_page_shows_catalog_warning(): void
    {
        $this->actingAsRole(User::ROLE_ADMIN);

        ProductCategory::query()->update(['is_active' => false]);

        $response = $this->get('/admin/products/categories');

        $response->assertOk();
        $response->assertSee('Thực đơn POS đang trống');
        $response->assertSee('Mở quản lý danh mục');
    }

    public function test_admin_pages_show_no_warning_when_catalog_is_healthy(): void
    {
        $this->actingAsRole(User::ROLE_ADMIN);

        ProductCategory::query()->update(['is_active' => true]);
        Product::query()->update(['is_active' => true]);
        ProductVariant::query()->update(['is_active' => true]);

        $this->get('/admin/products')->assertOk()->assertDontSee('Thực đơn POS đang trống');
        $this->get('/admin/products/categories')->assertOk()->assertDontSee('Thực đơn POS đang trống');
    }
}
