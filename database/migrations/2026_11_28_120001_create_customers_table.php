<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->string('name', 150);
            $table->string('phone', 30)->unique();
            $table->string('email', 150)->nullable();
            $table->date('birthday')->nullable();
            $table->string('address', 255)->nullable();

            // Hạng thành viên + số dư điểm (nguồn sự thật cho mọi giao dịch điểm).
            $table->string('tier', 20)->default('new');
            $table->integer('points_balance')->default(0);

            // Tổng chi tiêu / số đơn đã thanh toán, dùng để tính hạng và lịch sử mua.
            $table->decimal('total_spent', 14, 2)->default(0);
            $table->unsignedInteger('total_orders')->default(0);
            $table->timestamp('last_order_at')->nullable();

            $table->string('note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tier', 'total_spent']);
            $table->index('last_order_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
