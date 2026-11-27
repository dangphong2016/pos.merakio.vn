<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bổ sung các cột hồ sơ/đăng nhập cho users.
 *
 * Các cột này đã tồn tại trên database thực nhưng chưa từng được thêm bằng
 * migration (schema bị lệch), nên bản cài mới / môi trường test thiếu cột.
 * Kiểm tra từng cột để chạy an toàn trên cả database hiện hữu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'username')) {
                $table->string('username', 50)->nullable()->unique()->after('name');
            }

            if (! Schema::hasColumn('users', 'role')) {
                $table->string('role', 20)->default('staff')->after('password');
            }

            if (! Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('role');
            }

            if (! Schema::hasColumn('users', 'last_login_at')) {
                $table->timestamp('last_login_at')->nullable()->after('is_active');
            }
        });
    }

    public function down(): void
    {
        // Không xoá cột hồ sơ người dùng khi rollback để tránh mất dữ liệu thật.
    }
};
