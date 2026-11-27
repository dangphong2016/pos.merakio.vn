<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Order\Models\DiningArea;
use App\Modules\Order\Models\DiningTable;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\ProductVariant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Quản lý bàn/khu vực + QR gọi món tại bàn.
 *
 * Chạy trên MySQL hiện hữu trong một transaction rồi rollback để không đụng
 * dữ liệu thật. Schema bàn/khu vực chưa có migration đầy đủ cho SQLite nên
 * test tự bỏ qua khi chạy sqlite.
 */
class DiningQrOrderingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('DiningQrOrderingTest cần MySQL: schema bàn/khu vực chưa hỗ trợ SQLite.');
        }
    }

    private function account(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' dining test',
            'username' => $role.'_dining_'.uniqid(),
            'email' => uniqid().'@example.test',
            'password' => 'secret123',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    /** Bàn riêng cho test, không phụ thuộc dữ liệu vận hành đang có người dùng. */
    private function makeTable(string $suffix = ''): DiningTable
    {
        $suffix = $suffix !== '' ? $suffix : substr(uniqid(), -5);

        $area = DiningArea::create([
            'name' => 'Khu test '.$suffix,
            'code' => 'QAK'.$suffix,
            'sort_order' => 900,
            'status' => DiningArea::STATUS_ACTIVE,
        ]);

        return DiningTable::create([
            'area_id' => $area->id,
            'table_code' => 'QTB'.$suffix,
            'name' => 'Bàn test '.$suffix,
            'capacity' => 4,
            'status' => DiningTable::STATUS_AVAILABLE,
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_admin_creates_area_and_table_with_qr_token(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->post(route('admin.dining.areas.store'), [
            'name' => 'Khu test QR',
            'code' => 'QATST',
            'sort_order' => 90,
            'status' => 'active',
        ])->assertRedirect(route('admin.dining.areas.index'));

        $area = DiningArea::where('code', 'QATST')->firstOrFail();
        $this->assertSame(1, DiningArea::where('code', 'QATST')->count());

        $this->actingAs($admin)->post(route('admin.dining.tables.store'), [
            'name' => 'Bàn test QR',
            'table_code' => 'QAT01',
            'area_id' => $area->id,
            'capacity' => 6,
            'sort_order' => 1,
            'status' => 'available',
            'is_active' => '1',
        ])->assertRedirect(route('admin.dining.tables.index'));

        $table = DiningTable::where('table_code', 'QAT01')->firstOrFail();

        $this->assertTrue($table->is_active);
        $this->assertSame(48, strlen((string) $table->qr_token));
        $this->assertStringContainsString('/menu/'.$table->qr_token, $table->publicMenuUrl());

        // Không thể xóa khu vực còn bàn.
        $this->actingAs($admin)
            ->delete(route('admin.dining.areas.destroy', $area))
            ->assertSessionHasErrors('area');

        $this->assertDatabaseHas('dining_areas', ['id' => $area->id]);
    }

    public function test_non_admin_cannot_manage_dining_layout(): void
    {
        foreach ([User::ROLE_MANAGER, User::ROLE_STAFF, User::ROLE_KITCHEN] as $role) {
            $user = $this->account($role);

            foreach ([
                route('admin.dining.index'),
                route('admin.dining.tables.index'),
                route('admin.dining.areas.index'),
                route('admin.dining.qr'),
            ] as $url) {
                $response = $this->actingAs($user)->get($url);

                if ($role === User::ROLE_KITCHEN) {
                    // Bếp bị middleware đẩy về màn hình KDS, không vào được khu quản lý.
                    $response->assertRedirect(route('order.kitchen.index'));
                } else {
                    $response->assertForbidden();
                }
            }

            $newCode = 'QLAU'.substr(uniqid(), -4);

            $this->actingAs($user)->post(route('admin.dining.areas.store'), [
                'name' => 'Khu lậu',
                'code' => $newCode,
                'sort_order' => 99,
                'status' => 'active',
            ]);

            $this->assertDatabaseMissing('dining_areas', ['code' => $newCode]);
        }
    }

    public function test_guest_can_order_from_table_qr_and_order_reaches_kitchen(): void
    {
        $table = $this->makeTable('qr1');

        // Không có đơn mở nào trên bàn này trước khi test.
        $this->assertSame(0, Order::query()->where('dining_table_id', $table->id)->open()->count());

        $this->get(route('dining.menu.show', ['token' => $table->qr_token]))
            ->assertOk()
            ->assertSee('menu-app', false);

        $variant = ProductVariant::query()
            ->whereHas('product', fn ($query) => $query->where('is_active', true))
            ->where('is_active', true)
            ->orderBy('id')
            ->firstOrFail();

        $product = $variant->product()->with(['modifierGroups' => fn ($query) => $query->where('is_active', true)])->first();
        $modifiers = [];

        foreach ($product->modifierGroups as $group) {
            $picked = $group->modifiers()->where('is_active', true)->orderBy('sort_order')->first();

            if ($group->min_select > 0 && $picked) {
                $modifiers[] = $picked->id;
            }
        }

        $response = $this->postJson(route('dining.menu.order', ['token' => $table->qr_token]), [
            'customer_name' => 'Khách QR test',
            'note' => 'auto test',
            'items' => [[
                'variant_id' => $variant->id,
                'quantity' => 2,
                'note' => 'ít đá',
                'modifiers' => $modifiers,
            ]],
        ]);

        $response->assertOk()->assertJson(['ok' => true]);

        $order = Order::query()->where('dining_table_id', $table->id)->open()->latest('id')->firstOrFail();
        $orderId = $order->id;

        $this->assertSame(Order::SOURCE_QR, $order->source);
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertSame(1, $order->items()->count());
        $this->assertSame(2.0, (float) $order->items()->first()->quantity);
        $this->assertNotNull($order->items()->first()->sent_to_kitchen_at);
        $this->assertSame(1, Order::query()->where('dining_table_id', $table->id)->open()->count());
        $this->assertSame(DiningTable::STATUS_OCCUPIED, $table->fresh()->status);

        // Gọi thêm: cộng vào đúng đơn đang mở, không tạo đơn thứ hai.
        $this->postJson(route('dining.menu.order', ['token' => $table->qr_token]), [
            'items' => [[
                'variant_id' => $variant->id,
                'quantity' => 1,
                'modifiers' => $modifiers,
            ]],
        ])->assertOk()->assertJson(['ok' => true, 'order_id' => $orderId]);

        $this->assertSame(1, Order::query()->where('dining_table_id', $table->id)->open()->count());
        $this->assertSame(3.0, (float) $order->fresh()->items()->sum('quantity'));

        // Bàn đang phục vụ không thể tạm ẩn.
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)
            ->patch(route('admin.dining.tables.active', $table), ['is_active' => 0])
            ->assertSessionHasErrors('is_active');

        $this->assertTrue($table->fresh()->is_active);
    }

    public function test_qr_order_rejects_missing_required_modifiers(): void
    {
        $table = $this->makeTable('qr2');

        $variant = ProductVariant::query()
            ->whereHas('product.modifierGroups', fn ($query) => $query->where('is_active', true)->where('min_select', '>', 0))
            ->where('is_active', true)
            ->orderBy('id')
            ->firstOrFail();

        $this->postJson(route('dining.menu.order', ['token' => $table->qr_token]), [
            'items' => [[
                'variant_id' => $variant->id,
                'quantity' => 1,
                'modifiers' => [],
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors('modifiers');

        $this->assertSame(0, Order::query()->where('dining_table_id', $table->id)->where('source', Order::SOURCE_QR)->count());
    }

    public function test_inactive_table_qr_is_not_orderable(): void
    {
        $table = $this->makeTable('qr3');
        $table->update(['is_active' => false]);

        $this->postJson(route('dining.menu.order', ['token' => $table->qr_token]), [
            'items' => [[
                'variant_id' => ProductVariant::query()->where('is_active', true)->value('id'),
                'quantity' => 1,
            ]],
        ])->assertStatus(410);

        $this->assertSame(0, Order::query()->where('dining_table_id', $table->id)->open()->count());
    }
}
