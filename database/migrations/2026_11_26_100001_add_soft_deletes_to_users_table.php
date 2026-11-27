<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Xóa mềm tài khoản: nhân viên đã phát sinh đơn hàng / nhật ký / ca làm thì
 * không bao giờ bị xóa cứng, chỉ đánh dấu deleted_at để giữ toàn vẹn dữ liệu
 * và lịch sử đối soát.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'deleted_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->softDeletes()->after('is_active');
            });
        }
    }

    public function down(): void
    {
        // Không bỏ cột khi rollback để tránh mất dấu tài khoản đã lưu trữ.
    }
};
