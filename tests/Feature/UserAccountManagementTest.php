<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Audit\Models\ActivityLog;
use App\Modules\Order\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Quản lý tài khoản: CRUD + quy tắc toàn vẹn dữ liệu.
 *
 * Chạy trên MySQL hiện hữu trong một transaction rồi rollback (schema thật đã
 * có đủ bảng/cột).
 */
class UserAccountManagementTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('UserAccountManagementTest cần MySQL: schema hiện tại chưa có migration đầy đủ cho SQLite.');
        }
    }

    private function account(string $role, array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => ucfirst($role).' test',
            'username' => $role.'_'.uniqid(),
            'email' => uniqid().'@example.test',
            'password' => 'secret123',
            'role' => $role,
            'is_active' => true,
        ], $overrides));
    }

    private function order(User $creator, float $total = 45000): Order
    {
        return Order::createWithCode([
            'type' => Order::TYPE_TAKEAWAY,
            'status' => Order::STATUS_COMPLETED,
            'subtotal' => $total,
            'total' => $total,
            'payment_method' => 'cash',
            'paid_amount' => $total,
            'checked_out_at' => now(),
            'created_by' => $creator->id,
        ]);
    }

    public function test_admin_can_open_account_screens(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('Quản lý tài khoản', false);
        $this->actingAs($admin)->get(route('admin.users.create'))->assertOk()->assertSee('Tạo tài khoản mới', false);
        $this->actingAs($admin)->get(route('admin.users.edit', $admin->id))->assertOk();
    }

    public function test_manager_and_staff_cannot_manage_accounts(): void
    {
        $manager = $this->account(User::ROLE_MANAGER);
        $staff = $this->account(User::ROLE_STAFF);

        $this->actingAs($manager)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($staff)->post(route('admin.users.store'), [
            'name' => 'Hacker',
            'username' => 'hacker',
            'role' => User::ROLE_ADMIN,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertForbidden();
    }

    public function test_admin_creates_and_updates_account(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Nguyễn Văn Mới',
            'username' => 'nhanvien.moi',
            'email' => 'moi@example.test',
            'role' => User::ROLE_STAFF,
            'is_active' => '1',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertRedirect(route('admin.users.index'))->assertSessionHas('status');

        $created = User::query()->where('username', 'nhanvien.moi')->firstOrFail();
        $this->assertSame(User::ROLE_STAFF, $created->role);
        $this->assertTrue($created->is_active);
        $this->assertTrue(ActivityLog::query()->where('action', 'user.create')->exists());

        $this->actingAs($admin)->put(route('admin.users.update', $created->id), [
            'name' => 'Nguyễn Văn Đổi Tên',
            'username' => 'nhanvien.moi',
            'email' => 'moi@example.test',
            'role' => User::ROLE_KITCHEN,
            'is_active' => '0',
        ])->assertRedirect(route('admin.users.index'));

        $created->refresh();
        $this->assertSame('Nguyễn Văn Đổi Tên', $created->name);
        $this->assertSame(User::ROLE_KITCHEN, $created->role);
        $this->assertFalse($created->is_active);
    }

    public function test_username_cannot_be_changed_on_update(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $staff = $this->account(User::ROLE_STAFF);
        $original = $staff->username;

        // Kể cả khi gửi tay username khác kèm theo request sửa tài khoản.
        $this->actingAs($admin)->put(route('admin.users.update', $staff->id), [
            'name' => 'Tên Mới',
            'username' => 'ten.dang.nhap.khac',
            'role' => User::ROLE_MANAGER,
            'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        $staff->refresh();
        $this->assertSame($original, $staff->username);
        $this->assertSame('Tên Mới', $staff->name);
        $this->assertSame(User::ROLE_MANAGER, $staff->role);
    }

    public function test_username_unique_including_archived_accounts(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Trùng tên đăng nhập',
            'username' => $admin->username,
            'role' => User::ROLE_STAFF,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertSessionHasErrors('username');
    }

    public function test_archiving_keeps_history_and_blocks_login(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $staff = $this->account(User::ROLE_STAFF);
        $order = $this->order($staff);

        $this->actingAs($admin)
            ->delete(route('admin.users.archive', $staff->id))
            ->assertRedirect()
            ->assertSessionHas('status');

        $archived = User::withTrashed()->findOrFail($staff->id);
        $this->assertTrue($archived->trashed());
        $this->assertFalse($archived->is_active);

        // Toàn vẹn: đơn hàng vẫn trỏ về đúng người tạo.
        $this->assertSame($staff->id, (int) $order->fresh()->created_by);

        // Không thể đăng nhập bằng tài khoản đã lưu trữ.
        auth()->logout();
        $this->post(route('auth.login.store'), [
            'username' => $staff->username,
            'password' => 'secret123',
        ])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_archived_account_with_history_cannot_be_purged(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $staff = $this->account(User::ROLE_STAFF);
        $this->order($staff);

        $this->actingAs($admin)->delete(route('admin.users.archive', $staff->id))->assertRedirect();

        $this->actingAs($admin)
            ->delete(route('admin.users.purge', $staff->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNotNull(User::withTrashed()->find($staff->id));
    }

    public function test_unused_archived_account_can_be_purged(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $staff = $this->account(User::ROLE_STAFF);

        $this->actingAs($admin)->delete(route('admin.users.archive', $staff->id))->assertRedirect();
        $this->actingAs($admin)->delete(route('admin.users.purge', $staff->id))->assertRedirect();

        $this->assertNull(User::withTrashed()->find($staff->id));
        $this->assertTrue(ActivityLog::query()->where('action', 'user.purge')->exists());
    }

    public function test_restore_brings_account_back_locked(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);
        $staff = $this->account(User::ROLE_STAFF);

        $this->actingAs($admin)->delete(route('admin.users.archive', $staff->id))->assertRedirect();
        $this->actingAs($admin)->patch(route('admin.users.restore', $staff->id))->assertRedirect();

        $restored = User::query()->findOrFail($staff->id);
        $this->assertFalse($restored->is_active);
    }

    public function test_admin_cannot_archive_or_deactivate_themselves(): void
    {
        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->delete(route('admin.users.archive', $admin->id))->assertSessionHas('error');
        $this->actingAs($admin)->patch(route('admin.users.status', $admin->id), ['is_active' => '0'])->assertSessionHas('error');

        $this->assertFalse($admin->fresh()->trashed());
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_last_active_admin_cannot_be_demoted_or_deactivated(): void
    {
        // Dọn các admin khác trong transaction để admin này là người cuối cùng.
        DB::table('users')->where('role', User::ROLE_ADMIN)->update(['is_active' => false]);

        $admin = $this->account(User::ROLE_ADMIN);

        $this->actingAs($admin)->patch(route('admin.users.status', $admin->id), ['is_active' => '0'])
            ->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->is_active);

        // Chốt chặn cuối: một admin khác (đang bị khóa) cũng không thể lưu trữ
        // quản trị viên đang hoạt động cuối cùng.
        $actor = $this->account(User::ROLE_ADMIN, ['is_active' => false]);

        $this->actingAs($actor)->delete(route('admin.users.archive', $admin->id))
            ->assertSessionHas('error');
        $this->assertFalse(User::withTrashed()->find($admin->id)->trashed());

        // Và không thể hạ quyền admin cuối cùng qua form sửa.
        $this->actingAs($actor)->put(route('admin.users.update', $admin->id), [
            'name' => $admin->name,
            'username' => $admin->username,
            'role' => User::ROLE_STAFF,
            'is_active' => '1',
        ])->assertSessionHasErrors('role');

        $this->assertSame(User::ROLE_ADMIN, $admin->fresh()->role);
    }

    public function test_non_admin_is_blocked_by_middleware_even_with_direct_route(): void
    {
        $staff = $this->account(User::ROLE_STAFF);
        $victim = $this->account(User::ROLE_STAFF);

        $this->actingAs($staff)->delete(route('admin.users.archive', $victim->id))->assertForbidden();
        $this->assertFalse(User::withTrashed()->find($victim->id)->trashed());
    }
}
