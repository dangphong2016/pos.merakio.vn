<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Order\Models\Modifier;
use App\Modules\Order\Models\ModifierGroup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Quản lý tùy chọn món: phân quyền, CRUD nhóm + tùy chọn con, quy tắc chọn.
 *
 * Chạy trên MySQL hiện hữu trong một transaction rồi rollback để không đụng dữ liệu thật.
 */
class ModifierManagementTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('ModifierManagementTest cần MySQL: schema hiện tại chưa có migration đầy đủ cho SQLite.');
        }
    }

    private function account(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' modifier test',
            'username' => $role.'_'.uniqid(),
            'email' => uniqid().'@example.test',
            'password' => 'secret123',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Nhóm test '.uniqid(),
            'selection_type' => 'single',
            'min_select' => 1,
            'max_select' => 1,
            'sort_order' => 20,
            'is_active' => '1',
            'modifiers' => [
                ['name' => 'Đường 100%', 'price' => '0', 'is_default' => '1', 'is_active' => '1'],
                ['name' => 'Đường 50%', 'price' => '5.000', 'is_default' => '0', 'is_active' => '1'],
            ],
        ], $overrides);
    }

    public function test_admin_can_open_modifier_screens(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->get(route('admin.modifiers.index'))
            ->assertOk()->assertSee('Tùy chọn món', false);

        $this->actingAs($admin)->get(route('admin.modifiers.create'))
            ->assertOk()->assertSee('Tạo nhóm tùy chọn', false);

        $group = ModifierGroup::query()->firstOrFail();
        $this->actingAs($admin)->get(route('admin.modifiers.edit', $group))->assertOk();
    }

    public function test_only_admin_can_manage_modifiers(): void
    {
        $manager = $this->account(User::ROLE_MANAGER);
        $staff = $this->account(User::ROLE_STAFF);
        $kitchen = $this->account(User::ROLE_KITCHEN);

        foreach ([$manager, $staff] as $user) {
            $this->actingAs($user)->get(route('admin.modifiers.index'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.modifiers.store'), $this->payload())->assertForbidden();
        }

        // Tài khoản bếp bị middleware chặn thiết bị đẩy về màn hình pha chế (fail-closed).
        $this->actingAs($kitchen)->get(route('admin.modifiers.index'))
            ->assertRedirect(route('order.kitchen.index'));
    }

    public function test_store_creates_group_and_modifiers_with_normalized_rule(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $response = $this->actingAs($admin)->post(route('admin.modifiers.store'), $this->payload([
            'name' => 'Mức đá test',
            'max_select' => 9,
            'modifiers' => [
                ['name' => 'Đá nhiều', 'price' => '0', 'is_default' => '1', 'is_active' => '1'],
                ['name' => 'Đá ít', 'price' => '0', 'is_default' => '0', 'is_active' => '1'],
                ['name' => 'Đá nhiều', 'price' => '0', 'is_default' => '0', 'is_active' => '1'],
            ],
        ]));

        $response->assertRedirect(route('admin.modifiers.index'));

        $group = ModifierGroup::query()->where('name', 'Mức đá test')->firstOrFail();

        $this->assertSame('single', $group->selection_type);
        $this->assertSame(1, $group->max_select, 'Nhóm chọn 1 phải bị ép max_select = 1');
        $this->assertTrue($group->is_active);
        $this->assertSame(2, $group->modifiers()->count(), 'Tên tùy chọn trùng phải bị loại bỏ');
        $this->assertSame(1, $group->modifiers()->where('is_default', true)->count());
        $this->assertSame('Đá nhiều', $group->modifiers()->orderBy('sort_order')->first()->name);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'modifier.group_create',
            'subject_type' => 'ModifierGroup',
            'subject_id' => $group->id,
        ]);
    }

    public function test_validation_rejects_invalid_selection_rules(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->post(route('admin.modifiers.store'), $this->payload([
            'selection_type' => 'multiple',
            'min_select' => 3,
            'max_select' => 2,
        ]))->assertSessionHasErrors('max_select');

        $this->actingAs($admin)->post(route('admin.modifiers.store'), $this->payload([
            'selection_type' => 'single',
            'min_select' => 1,
            'modifiers' => [
                ['name' => 'Không mặc định', 'price' => '0', 'is_default' => '0', 'is_active' => '1'],
            ],
        ]))->assertSessionHasErrors('modifiers');

        $this->actingAs($admin)->post(route('admin.modifiers.store'), $this->payload([
            'modifiers' => [],
        ]))->assertSessionHasErrors('modifiers');
    }

    public function test_update_syncs_modified_added_and_removed_options(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->post(route('admin.modifiers.store'), $this->payload([
            'name' => 'Topping test',
            'selection_type' => 'multiple',
            'min_select' => 0,
            'max_select' => 0,
            'modifiers' => [
                ['name' => 'Trân châu', 'price' => '5000', 'is_default' => '0', 'is_active' => '1'],
                ['name' => 'Thạch', 'price' => '4000', 'is_default' => '0', 'is_active' => '1'],
            ],
        ]))->assertRedirect();

        $group = ModifierGroup::query()->where('name', 'Topping test')->firstOrFail();
        $rows = $group->modifiers()->orderBy('sort_order')->get();
        $keep = $rows[0];
        $removed = $rows[1];

        $this->actingAs($admin)->put(route('admin.modifiers.update', $group), [
            'name' => 'Topping test',
            'selection_type' => 'multiple',
            'min_select' => 0,
            'max_select' => 0,
            'sort_order' => 5,
            'is_active' => '1',
            'modifiers' => [
                ['id' => $keep->id, 'name' => 'Trân châu', 'price' => '7000', 'is_default' => '1', 'is_active' => '1'],
                ['id' => '', 'name' => 'Pudding', 'price' => '6000', 'is_default' => '0', 'is_active' => '1'],
            ],
        ])->assertRedirect(route('admin.modifiers.index'));

        $group->refresh()->load('modifiers');

        $this->assertSame(2, $group->modifiers->count());
        $this->assertSame('7000.00', (string) $group->modifiers->firstWhere('id', $keep->id)->price);
        $this->assertTrue((bool) $group->modifiers->firstWhere('id', $keep->id)->is_default);
        $this->assertNull($group->modifiers->firstWhere('id', $removed->id));
        $this->assertNotNull($group->modifiers->firstWhere('name', 'Pudding'));
        $this->assertSame(5, $group->sort_order);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'modifier.group_update',
            'subject_id' => $group->id,
        ]);
    }

    public function test_toggle_changes_group_state(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $group = ModifierGroup::query()->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.modifiers.toggle', $group), ['is_active' => 0])
            ->assertRedirect();

        $this->assertFalse($group->fresh()->is_active);

        $this->actingAs($admin)->patch(route('admin.modifiers.toggle', $group), ['is_active' => 1])
            ->assertRedirect();

        $this->assertTrue($group->fresh()->is_active);
    }

    public function test_delete_is_blocked_when_group_is_attached_to_products(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->post(route('admin.modifiers.store'), $this->payload([
            'name' => 'Nhóm đang dùng test',
        ]))->assertRedirect();

        $group = ModifierGroup::query()->where('name', 'Nhóm đang dùng test')->firstOrFail();
        $productId = DB::table('products')->value('id');

        if (! $productId) {
            $this->markTestSkipped('CSDL chưa có sản phẩm để kiểm tra ràng buộc.');
        }

        DB::table('product_modifier_group')->insert([
            'product_id' => $productId,
            'modifier_group_id' => $group->id,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->delete(route('admin.modifiers.destroy', $group))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('modifier_groups', ['id' => $group->id]);
    }

    public function test_delete_removes_unused_group_and_its_options(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->post(route('admin.modifiers.store'), $this->payload([
            'name' => 'Nhóm xóa được test',
        ]))->assertRedirect();

        $group = ModifierGroup::query()->where('name', 'Nhóm xóa được test')->firstOrFail();
        $group->load('modifiers');
        $modifierIds = $group->modifiers->pluck('id')->all();

        $this->actingAs($admin)->delete(route('admin.modifiers.destroy', $group))
            ->assertRedirect(route('admin.modifiers.index'));

        $this->assertDatabaseMissing('modifier_groups', ['id' => $group->id]);
        $this->assertSame(0, Modifier::query()->whereIn('id', $modifierIds)->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'modifier.group_destroy']);
    }
}
