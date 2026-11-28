<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();

            // earn (cộng khi thanh toán) | redeem (trừ khi dùng điểm) | adjust (thủ công) | refund
            $table->string('type', 20);
            $table->integer('points');          // có dấu: cộng dương, trừ âm
            $table->integer('balance_after')->default(0);
            $table->decimal('amount', 12, 2)->default(0); // giá trị đơn/giá trị quy đổi
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['customer_id', 'created_at']);
            // Mỗi đơn chỉ có tối đa 1 giao dịch earn và 1 redeem — chống cộng/trừ trùng.
            $table->unique(['order_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_point_transactions');
    }
};
