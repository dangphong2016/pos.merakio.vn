<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_refunds', function (Blueprint $table) {
            // Điểm đã hoàn lại cho khách (khách từng dùng điểm) và điểm đã thu hồi
            // (điểm đã tích của đơn). Ghi theo từng yêu cầu hoàn tiền.
            $table->unsignedInteger('points_restored')->default(0)->after('decision_note');
            $table->unsignedInteger('points_reversed')->default(0)->after('points_restored');
            $table->timestamp('loyalty_applied_at')->nullable()->after('points_reversed');
        });

        Schema::table('customer_point_transactions', function (Blueprint $table) {
            // FK orders cần một index trên order_id; unique (order_id, type) trước đây
            // đang được dùng thay nên phải tạo index riêng trước khi bỏ unique.
            $table->index('order_id');
            $table->dropUnique(['order_id', 'type']);
            $table->index(['order_id', 'type']);

            $table->foreignId('order_refund_id')->nullable()->after('order_id')
                ->constrained('order_refunds')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_point_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_refund_id');
            $table->dropIndex(['order_id', 'type']);
            $table->dropIndex(['order_id']);
            $table->unique(['order_id', 'type']);
        });

        Schema::table('order_refunds', function (Blueprint $table) {
            $table->dropColumn(['points_restored', 'points_reversed', 'loyalty_applied_at']);
        });
    }
};
