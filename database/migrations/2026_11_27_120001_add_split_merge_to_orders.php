<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Truy vết chuỗi tách/gộp: đơn tách ra biết đơn gốc, đơn bị gộp biết
        // đơn đích. Không đổi hành vi cũ của orders ngoài 2 cột nullable này.
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('split_from_order_id')
                ->nullable()
                ->after('promotion_name')
                ->constrained('orders')
                ->nullOnDelete();
            $table->foreignId('merged_into_order_id')
                ->nullable()
                ->after('split_from_order_id')
                ->constrained('orders')
                ->nullOnDelete();
        });

        // Nhật ký thao tác tách/gộp: món nào đã chuyển, giá trị bao nhiêu, ai làm.
        Schema::create('order_operations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // split | merge
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('related_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->decimal('moved_total', 12, 2)->default(0);
            $table->json('items')->nullable();
            $table->string('reason', 200)->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'created_at']);
            $table->index('order_id');
            $table->index('related_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_operations');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merged_into_order_id');
            $table->dropConstrainedForeignId('split_from_order_id');
        });
    }
};
